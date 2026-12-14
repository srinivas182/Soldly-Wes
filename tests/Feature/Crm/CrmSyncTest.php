<?php

namespace Tests\Feature\Crm;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Connectors\FakeCrmConnector;
use App\Domain\Crm\CrmConnections;
use App\Domain\Crm\CrmRecord;
use App\Domain\Crm\CrmSync;
use App\Domain\Crm\Jobs\RunCrmSync;
use App\Domain\Crm\Models\CrmChange;
use App\Domain\Crm\Models\CrmConflict;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmLink;
use App\Domain\Crm\Models\CrmReview;
use App\Domain\Crm\Notifications\CrmFailing;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Sprint 14.1: the sync engine, "Your CRM" and its safeguards, against a fake CRM. */
class CrmSyncTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    private FakeCrmConnector $crm;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['email' => 'pat@harbour.test']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['email' => 'amy@harbour.test']);
        $this->crm = new FakeCrmConnector;
        $this->crm->users = [['id' => 'u1', 'name' => 'Amy Agent', 'email' => 'amy@harbour.test'], ['id' => 'u2', 'name' => 'Old Staff', 'email' => 'gone@harbour.test']];
        app(CrmConnectors::class)->fake('vaultre', $this->crm);
    }

    private function connect(): CrmConnection
    {
        $this->actingAs($this->principal)->post('/agency/crm', ['crm' => 'vaultre', 'credentials' => ['token' => 'tok']])->assertSessionHasNoErrors();

        return CrmConnection::query()->sole();
    }

    private function live(): CrmConnection
    {
        $c = $this->connect();
        $this->post("/agency/crm/{$c->id}/start")->assertSessionHasNoErrors();

        return $c->fresh() ?? $c;
    }

    private function contact(array $attributes = []): Contact
    {
        return Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'mobile' => '+61412000111', 'kind' => 'buyer', 'source' => 'enquiry', ...$attributes]);
    }

    public function test_connecting_checks_the_details_and_matches_staff_by_email(): void
    {
        $this->actingAs($this->principal)->post('/agency/crm', ['crm' => 'vaultre', 'credentials' => ['token' => 'bad']])->assertSessionHasErrors(['credentials' => 'The CRM didn’t accept the access token.']);
        $this->post('/agency/crm', ['crm' => 'vaultre', 'credentials' => ['token' => '']])->assertSessionHasErrors('credentials');

        $c = $this->connect();
        $this->assertSame(['setup', 'Harbour Realty (CRM)', 'acct-1'], [$c->status, $c->account_name, $c->remote_account_id]);
        $this->assertSame('tok', $c->credential('token'));
        $this->assertStringNotContainsString('tok', (string) json_encode($c->toArray())); // never shown again
        $links = $c->userLinks()->orderBy('remote_id')->get();
        $this->assertSame([$this->agent->id, null], [$links[0]->user_id, $links[1]->user_id]);

        $this->put("/agency/crm/{$c->id}/staff", ['links' => ['u2' => $this->principal->id]])->assertSessionHasNoErrors();
        $this->assertSame($this->principal->id, $c->userLinks()->where('remote_id', 'u2')->value('user_id'));

        $this->get('/agency/crm')->assertOk()->assertInertia(fn ($page) => $page->component('areas/agency/crm')
            ->where('connections.0.state.label', 'Not syncing yet')->where('connections.0.directions.listing', 'to_crm')->has('connections.0.staff', 2));
    }

    public function test_only_principals_and_admins_manage_the_crm(): void
    {
        $this->actingAs($this->agent)->get('/agency/crm')->assertForbidden();
        $other = Agency::factory()->create();
        $theirs = CrmConnection::query()->create(['agency_id' => $other->id, 'crm' => 'vaultre', 'status' => 'active']);
        $this->actingAs($this->principal)->post("/agency/crm/{$theirs->id}/pause", ['paused' => true])->assertNotFound();
    }

    public function test_the_preview_counts_without_changing_anything_and_the_first_sync_matches_people(): void
    {
        $known = $this->contact();
        $byMobile = $this->contact(['name' => 'Cal Ng', 'email' => null, 'mobile' => '+61412000222']);
        $sameName = $this->contact(['name' => 'Dee Fox', 'email' => 'dee@one.test', 'mobile' => null]);
        $onlyHere = $this->contact(['name' => 'Eve Ho', 'email' => 'eve@buyer.test', 'mobile' => null]);
        $this->crm->put('contact', 'c1', ['name' => 'Bea Lee', 'email' => 'BEA@buyer.test', 'mobile' => null, 'kind' => 'buyer', 'opted_out' => false, 'owner' => 'u1']);
        $this->crm->put('contact', 'c2', ['name' => 'Calvin Ng', 'email' => 'cal@buyer.test', 'mobile' => '0412 000 222', 'kind' => 'buyer', 'opted_out' => false]);
        $this->crm->put('contact', 'c3', ['name' => 'Dee Fox', 'email' => 'dee@two.test', 'kind' => 'buyer', 'opted_out' => false]);
        $this->crm->put('contact', 'c4', ['name' => 'Fay Kim', 'email' => 'fay@buyer.test', 'mobile' => '0412 000 444', 'kind' => 'vendor', 'opted_out' => false]);

        $c = $this->connect();
        $this->post("/agency/crm/{$c->id}/preview")->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('previewed', $c->status);
        $this->assertSame(['new' => 1, 'merge' => 2, 'review' => 1, 'listings_in' => 0, 'out' => 2], $c->preview['counts'] ?? null);
        $this->assertSame([['crm' => 'Dee Fox', 'soldly' => 'Dee Fox']], $c->preview['reviews'] ?? null);
        $this->assertSame(4, Contact::query()->count());
        $this->assertSame([], $this->crm->saves);

        $this->post("/agency/crm/{$c->id}/start")->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('active', $c->status);
        $this->assertTrue($c->undo_until?->between(now()->addDays(6), now()->addDays(7)) ?? false);

        // Matched by email: blanks filled both ways, the agent comes from staff matching.
        $known->refresh();
        $this->assertSame($this->agent->id, $known->agent_id);
        $this->assertNull($known->owner_user_id); // an agency contact, not a private seller's (Sprint 34.2)
        $this->assertSame('+61412000111', $this->crm->records['contact']['c1']['values']['mobile']);
        // Matched by mobile; both had names, the newest (the CRM's, just now) wins and the other is kept.
        $this->assertSame('Calvin Ng', $byMobile->fresh()?->name);
        $this->assertSame(['name', 'Cal Ng', 'Calvin Ng', 'remote'], CrmConflict::query()->get(['field', 'local_value', 'remote_value', 'kept'])->map(fn ($x) => array_values($x->only(['field', 'local_value', 'remote_value', 'kept'])))->first());
        // Same name only: never merged automatically.
        $review = CrmReview::query()->sole();
        $this->assertSame(['match', 'c3', $sameName->id], [$review->kind, $review->remote_id, $review->local_id]);
        // New in the CRM: added here, with no marketing consent.
        $fay = Contact::query()->where('email', 'fay@buyer.test')->sole();
        $this->assertSame(['crm', 'vendor', '+61412000444', false], [$fay->source, $fay->kind, $fay->mobile, $fay->canMarket()]);
        // Only in SoldSolo: added to the CRM.
        $this->assertSame('eve@buyer.test', collect($this->crm->records['contact'])->firstWhere('values.name', 'Eve Ho')['values']['email'] ?? null);
        $this->assertNotNull(CrmLink::query()->where('local_type', 'contact')->where('local_id', $onlyHere->id)->first());

        $this->post("/agency/crm/reviews/{$review->id}", ['outcome' => 'separate'])->assertSessionHasNoErrors();
        $this->assertSame(2, Contact::query()->where('name', 'Dee Fox')->count());
        $this->assertSame(2, CrmLink::query()->whereIn('remote_id', ['c3'])->count() + CrmLink::query()->where('local_id', $sameName->id)->count());

        // Undo within 7 days: added records removed, changed fields put back.
        $undo = $this->post("/agency/crm/{$c->id}/undo")->assertSessionHasNoErrors();
        $undo->assertSessionHas('status', fn ($s) => str_contains($s, 'Syncing is paused') && str_contains($s, 'still there'));
        $this->assertNull(Contact::query()->where('email', 'fay@buyer.test')->first());
        $this->assertSame('Cal Ng', $byMobile->fresh()?->name);
        $this->assertSame('paused', $c->fresh()?->status);
        $this->assertSame(0, CrmLink::query()->where('from_first_sync', true)->count());
    }

    public function test_changes_merge_field_by_field_and_the_newest_wins_a_clash(): void
    {
        $bea = $this->contact();
        $c = $this->live();
        $remoteId = (string) CrmLink::query()->where('local_id', $bea->id)->value('remote_id');
        $this->crm->saves = [];

        // Different fields on each side: both kept.
        $bea->update(['name' => 'Beatrice Lee']);
        $this->assertSame([['type' => 'contact', 'id' => $remoteId, 'values' => ['name' => 'Beatrice Lee']]], $this->crm->saves);
        $this->crm->put('contact', $remoteId, array_merge($this->crm->records['contact'][$remoteId]['values'], ['mobile' => '+61499000999']), now()->addMinute());
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertSame(['Beatrice Lee', '+61499000999'], [$bea->fresh()?->name, $bea->fresh()?->mobile]);
        $this->assertCount(1, $this->crm->saves); // applying the CRM's change didn't echo back

        // Same field on both sides: the newer one wins, the other is kept to swap back.
        $this->travel(2)->minutes();
        $c->update(['status' => 'paused']); // a change made while paused waits in SoldSolo
        $bea->update(['email' => 'bea@new.test']);
        $c->update(['status' => 'active']);
        $this->crm->put('contact', $remoteId, array_merge($this->crm->records['contact'][$remoteId]['values'], ['email' => 'bea@crm.test']), now()->addMinutes(5));
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertSame('bea@crm.test', $bea->fresh()?->email);
        $conflict = CrmConflict::query()->where('field', 'email')->sole();
        $this->assertSame(['bea@new.test', 'bea@crm.test', 'remote'], [$conflict->local_value, $conflict->remote_value, $conflict->kept]);

        $this->post("/agency/crm/conflicts/{$conflict->id}/swap")->assertSessionHasNoErrors();
        $this->assertSame('bea@new.test', $bea->fresh()?->email);
        $this->assertSame('bea@new.test', $this->crm->records['contact'][$remoteId]['values']['email']);
        $this->assertNotNull($conflict->fresh()?->resolved_at);
    }

    public function test_an_unsubscribe_always_wins_both_ways(): void
    {
        $bea = $this->contact();
        $cal = $this->contact(['name' => 'Cal Ng', 'email' => 'cal@buyer.test', 'mobile' => null]);
        app(Contacts::class)->giveConsent($cal, 'enquiry_form');
        $c = $this->live();
        $beaRemote = (string) CrmLink::query()->where('local_id', $bea->id)->value('remote_id');
        $calRemote = (string) CrmLink::query()->where('local_id', $cal->id)->value('remote_id');

        app(Contacts::class)->optOut($bea);
        $this->assertTrue($this->crm->records['contact'][$beaRemote]['values']['opted_out']);

        $this->crm->put('contact', $calRemote, array_merge($this->crm->records['contact'][$calRemote]['values'], ['opted_out' => true]), now()->addMinute());
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertNotNull($cal->fresh()?->opted_out_at);
        $this->assertFalse($cal->fresh()?->canMarket());

        // A CRM saying "subscribed" never undoes an unsubscribe.
        $this->crm->put('contact', $beaRemote, array_merge($this->crm->records['contact'][$beaRemote]['values'], ['opted_out' => false]), now()->addMinutes(2));
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertNotNull($bea->fresh()?->opted_out_at);
        $this->assertTrue($this->crm->records['contact'][$beaRemote]['values']['opted_out']);
    }

    public function test_soldly_activity_goes_into_the_crm_as_notes(): void
    {
        $bea = $this->contact();
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active, 'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
        $c = $this->live();
        $listingRemote = (string) CrmLink::query()->where('local_type', 'listing')->where('local_id', $listing->id)->value('remote_id');
        $this->assertNotSame('', $listingRemote); // listings start in SoldSolo by default

        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'phone' => null, 'message' => 'Is there parking?'], EnquirySource::Domain);
        $notes = collect($this->crm->saves)->where('type', 'note')->values();
        $this->assertCount(2, $notes);
        $this->assertSame(['contact', (string) CrmLink::query()->where('local_id', $bea->id)->where('local_type', 'contact')->value('remote_id')], [$notes[0]['values']['about_type'], $notes[0]['values']['about']]);
        $this->assertStringContainsString('Enquiry (Domain) from Bea Lee about 12 Harbour St', $notes[0]['values']['body']);
        $this->assertSame(['listing', $listingRemote], [$notes[1]['values']['about_type'], $notes[1]['values']['about']]);

        $c->update(['directions' => array_merge(CrmConnection::DEFAULT_DIRECTIONS, ['activity' => 'off'])]);
        $before = count($this->crm->saves);
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'phone' => null, 'message' => 'Again'], EnquirySource::Domain);
        $this->assertCount($before, $this->crm->saves);
    }

    public function test_listings_can_start_in_the_crm_and_published_ones_only_take_content_changes(): void
    {
        $this->crm->put('listing', 'p1', ['listing_type' => 'sale', 'property_type' => 'townhouse', 'street_number' => '4', 'street_name' => 'Ocean Rd', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'headline' => 'Bright townhouse', 'description' => 'Two levels.', 'price_min' => 950000, 'bedrooms' => 3, 'status' => 'active', 'owner' => 'u1']);
        $this->crm->put('listing', 'p2', ['street_name' => 'Old St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'status' => 'sold']);
        $c = $this->connect();
        $this->put("/agency/crm/{$c->id}/directions", ['directions' => ['listing' => 'from_crm', 'contact' => 'nonsense']])->assertSessionHasNoErrors();
        $this->assertSame(['from_crm', 'both'], [$c->fresh()?->direction('listing'), $c->fresh()?->direction('contact')]);
        $this->post("/agency/crm/{$c->id}/start");

        $listing = Listing::acrossAgencies()->where('agency_id', $this->agency->id)->sole();
        $this->assertSame([ListingStatus::Draft, 'crm', 'townhouse', 'Bright townhouse', 950000, $this->agent->id], [$listing->status, $listing->source, $listing->property_type, $listing->headline, $listing->price_min, $listing->lead_agent_id]);
        $this->assertSame('Not for sale now, so it wasn’t added to SoldSolo.', CrmChange::query()->where('remote_id', 'p2')->value('message'));

        $listing->forceFill(['status' => ListingStatus::Active])->saveQuietly();
        $this->crm->put('listing', 'p1', array_merge($this->crm->records['listing']['p1']['values'], ['headline' => 'Bright, renovated townhouse', 'street_name' => 'Wrong Rd']), now()->addMinute());
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertSame(['Bright, renovated townhouse', 'Ocean Rd'], [$listing->fresh()?->headline, $listing->fresh()?->street_name]);
        $this->assertSame([], collect($this->crm->saves)->where('type', 'listing')->all()); // from the CRM only: nothing goes back
    }

    public function test_deletions_are_never_copied_blindly(): void
    {
        $bea = $this->contact();
        $cal = $this->contact(['name' => 'Cal Ng', 'email' => 'cal@buyer.test', 'mobile' => null]);
        $c = $this->live();
        $beaRemote = (string) CrmLink::query()->where('local_id', $bea->id)->value('remote_id');

        $this->crm->records['contact'][$beaRemote]['deleted'] = true;
        $this->crm->records['contact'][$beaRemote]['updated'] = now()->addMinute();
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertSoftDeleted($bea);
        $review = CrmReview::query()->where('side', 'remote')->sole();
        $this->assertStringContainsString('archived in SoldSolo', $review->summary);
        $this->post("/agency/crm/reviews/{$review->id}", ['outcome' => 'restore'])->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted($bea);

        $cal->delete();
        $local = CrmReview::query()->where('side', 'local')->sole();
        $this->assertStringContainsString('still in Test CRM', $local->summary);
        $this->assertFalse($this->crm->records['contact'][(string) CrmLink::query()->where('local_id', $cal->id)->value('remote_id')]['deleted']);
    }

    public function test_refusals_are_explained_and_can_be_sent_again_and_outages_email_principals_once(): void
    {
        $c = $this->live();
        $this->crm->refuse = 'The CRM refused it: mobile number is too short.';
        $bea = $this->contact();
        $failed = CrmChange::query()->where('result', 'failed')->sole();
        $this->assertSame(['The CRM refused it: mobile number is too short.', "/agency/contacts/{$bea->id}", ['type' => 'contact', 'id' => $bea->id]], [$failed->message, $failed->fix_url, $failed->retry]);

        $this->crm->refuse = null;
        $this->actingAs($this->principal)->post("/agency/crm/changes/{$failed->id}/retry")->assertSessionHasNoErrors();
        $this->assertNotNull(CrmLink::query()->where('local_id', $bea->id)->first());

        $this->crm->down = 'Test CRM is busy; trying again shortly.';
        app(RunCrmSync::class, ['connectionId' => $c->id, 'mode' => 'poll'])->handle(app(CrmConnections::class), app(CrmSync::class));
        $c->refresh();
        $this->assertSame(['failing', 'Test CRM is busy; trying again shortly.'], [$c->status, $c->last_error]);
        $this->get('/agency/crm')->assertInertia(fn ($page) => $page->where('connections.0.state.label', 'Needs attention'));

        $this->artisan('soldly:crm:sync')->assertSuccessful();
        Notification::assertNothingSent();
        $this->travel(61)->minutes();
        $this->artisan('soldly:crm:sync')->assertSuccessful();
        $this->artisan('soldly:crm:sync')->assertSuccessful();
        Notification::assertSentToTimes($this->principal, CrmFailing::class, 1);

        $this->crm->down = null;
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertSame(['active', null, null], [$c->fresh()?->status, $c->fresh()?->failing_since, $c->fresh()?->alerted_at]);
    }

    public function test_limits_are_respected_and_large_syncs_resume(): void
    {
        $crm = new FakeCrmConnector(types: ['contact'], limit: 3);
        $crm->pageSize = 2;
        app(CrmConnectors::class)->fake('vaultre', $crm);
        foreach (range(1, 9) as $i) {
            $crm->put('contact', "c{$i}", ['name' => "Person {$i}", 'email' => "p{$i}@buyer.test", 'kind' => 'buyer', 'opted_out' => false]);
        }
        $c = $this->connect();
        $this->post("/agency/crm/{$c->id}/start");
        $c->refresh();
        $this->assertSame('syncing', $c->status);
        $this->assertSame(6, Contact::query()->count()); // 3 calls of 2, then paused for the hour
        $this->assertStringContainsString('stay within', (string) $c->last_error);

        $this->travel(61)->minutes();
        $this->artisan('soldly:crm:sync')->assertSuccessful();
        $this->assertSame(9, Contact::query()->count());
        $this->assertSame('active', $c->fresh()?->status);
    }

    public function test_webhooks_apply_changes_at_once_and_reject_bad_signatures(): void
    {
        $c = $this->live();
        $this->postJson('/crm/webhooks/vaultre/'.$c->uuid, ['records' => [['type' => 'contact', 'id' => 'w1', 'values' => ['name' => 'Gus Day', 'email' => 'gus@buyer.test']]]])->assertStatus(401);
        $this->postJson('/crm/webhooks/vaultre/'.$c->uuid, ['records' => [['type' => 'contact', 'id' => 'w1', 'values' => ['name' => 'Gus Day', 'email' => 'gus@buyer.test', 'kind' => 'buyer']]]], ['X-Test-Signature' => 'ok'])
            ->assertOk()->assertJson(['records' => 1]);
        $this->assertSame('Gus Day', Contact::query()->where('email', 'gus@buyer.test')->value('name'));
        $this->postJson('/crm/webhooks/vaultre', ['accountid' => 'acct-1', 'records' => [['type' => 'contact', 'id' => 'w2', 'values' => ['name' => 'Hal Ito', 'email' => 'hal@buyer.test']]]], ['X-Test-Signature' => 'ok'])->assertOk();
        $this->assertNotNull(Contact::query()->where('email', 'hal@buyer.test')->first());
    }

    public function test_prospects_and_their_notes_sync_and_the_recheck_lists_differences(): void
    {
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'name' => 'Ivy Moss', 'address' => '9 Bay St, Manly', 'stage' => 'appraisal_booked', 'source' => 'website', 'expected_price' => 1200000]);
        $c = $this->live();
        $dealRemote = (string) CrmLink::query()->where('local_type', 'deal')->value('remote_id');
        $this->assertSame(['Ivy Moss', 'appraisal_booked', 'u1'], [$this->crm->records['deal'][$dealRemote]['values']['name'], $this->crm->records['deal'][$dealRemote]['values']['stage'], $this->crm->records['deal'][$dealRemote]['values']['owner']]);

        app(Pipeline::class)->activity($deal, $this->agent, 'call', 'Vendor keen to list in March.');
        $note = collect($this->crm->saves)->where('type', 'note')->last();
        $this->assertSame(['deal', $dealRemote, 'Vendor keen to list in March.'], [$note['values']['about_type'], $note['values']['about'], $note['values']['body']]);

        $this->crm->put('note', 'n1', ['about_type' => 'deal', 'about' => $dealRemote, 'body' => 'Called back from the CRM.', 'kind' => 'call', 'at' => now()->toIso8601String()]);
        app(CrmSync::class)->apply($c, new CrmRecord('note', 'n1', $this->crm->records['note']['n1']['values'], now()));
        app(CrmSync::class)->apply($c, new CrmRecord('note', 'n1', $this->crm->records['note']['n1']['values'], now()));
        $this->assertSame(1, $deal->activities()->where('body', 'Called back from the CRM.')->count());

        $this->crm->put('contact', 'extra', ['name' => 'Not linked']);
        $this->actingAs($this->principal)->post("/agency/crm/{$c->id}/recheck")->assertSessionHas('status', fn ($s) => str_contains($s, 'Contacts: 0 in SoldSolo, 1 in Test CRM, 0 linked. 1 in Test CRM aren’t linked yet.'));
    }
}
