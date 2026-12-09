<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Authorities\Authorities;
use App\Domain\Authorities\Models\ListingAuthority;
use App\Domain\Authorities\Notifications\AuthorityNotice;
use App\Domain\Contact\Models\Contact;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Listing\Review\ReviewStatus;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Pdf\TextReport;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AuthoritiesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 1 March 2027, 10am in Sydney.
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Sydney'));
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        Storage::fake('local');
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'NSW', 'licence_number' => '10012345']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        AgentProfile::acrossAgencies()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam', 'phone' => '0412 000 111', 'licence_number' => '20012345', 'licence_state' => 'NSW']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function deal(string $state, string $suburb): PipelineDeal
    {
        $s = Suburb::factory()->create(['name' => $suburb, 'postcode' => $state === 'VIC' ? '3999' : ($state === 'QLD' ? '4999' : '2999'), 'state' => $state]);

        return PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Olive Owner', 'email' => 'olive@owner.test', 'phone' => '0412 345 678',
            'address' => '12 Beach Rd, '.$suburb, 'suburb_id' => $s->id, 'property_type' => 'house', 'source' => 'manual', 'stage' => 'proposal_sent', 'expected_price' => 1000000, 'commission_percent' => '2.00']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function fields(array $overrides = []): array
    {
        return [
            'form' => 'soldly', 'authority_type' => 'exclusive', 'starts_on' => '2027-03-01', 'ends_on' => '2027-05-30', 'price_low' => 1000000, 'price_high' => 1100000,
            'comparables' => [['address' => '3 Beach Rd', 'price' => 990000, 'sold' => '2027-01-10'], ['address' => '9 Shell St', 'price' => 1020000, 'sold' => '2026-12-01'], ['address' => '2 Kelp Ave', 'price' => 960000, 'sold' => '2026-11-20']],
            'commission_percent' => 2, 'marketing' => [['item' => 'Photography', 'cost' => 450]],
            'owners' => [['name' => 'Olive Owner', 'email' => 'olive@owner.test', 'mobile' => '0412 345 678'], ['name' => 'Oscar Owner', 'email' => 'oscar@owner.test', 'mobile' => '0412 345 679']],
            ...$overrides,
        ];
    }

    private function sign(ListingAuthority $a): void
    {
        $envelope = Envelope::query()->findOrFail($a->refresh()->envelope_id);
        $envelope->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        app(Outbox::class)->record('envelope', $envelope->id, 'envelope.completed', ['kind' => 'agency_agreement']);
        $this->artisan('soldly:outbox:dispatch');
    }

    public function test_a_victorian_authority_needs_the_estimated_selling_price_and_creates_the_listing_when_signed(): void
    {
        $deal = $this->deal('VIC', 'Seaview');
        $this->actingAs($this->sam)->post('/agent/pipeline/'.$deal->id.'/authority')->assertRedirect();
        $a = ListingAuthority::query()->sole();
        $this->assertSame('VIC', $a->state);
        $this->get('/agent/authorities/'.$a->id)->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/authority')
            ->where('problems', fn ($x) => collect($x)->contains(fn ($m) => str_contains($m, 'three most comparable'))));

        $this->put('/agent/authorities/'.$a->id, $this->fields(['price_high' => 1200000]))->assertSessionHas('status');
        $this->assertContains('In Victoria the estimated selling price can be a single price or a range of at most 10%.', app(Authorities::class)->problems($a->refresh()));
        $this->put('/agent/authorities/'.$a->id, $this->fields());
        $this->post('/agent/authorities/'.$a->id.'/send')->assertSessionHas('status');

        $a->refresh();
        $this->assertSame('signing', $a->status);
        $envelope = Envelope::query()->findOrFail($a->envelope_id);
        $this->assertSame('agency_agreement', $envelope->kind);
        $this->assertSame(['seller', 'seller', 'agent'], $envelope->signers()->orderBy('position')->pluck('role')->all());
        $listing = Listing::acrossAgencies()->findOrFail($a->listing_id);
        $this->assertSame(ListingStatus::Draft, $listing->status);
        $this->assertSame($this->agency->id, $listing->agency_id);
        $this->assertSame($this->sam->id, $listing->lead_agent_id);
        $this->assertSame('12', $listing->street_number);

        $this->sign($a);
        $a->refresh();
        $this->assertSame('signed', $a->status);
        $this->assertNull($a->cooling_off_ends_at); // no cooling-off in Victoria
        $this->assertSame('authority_signed', $deal->refresh()->stage);
        $this->assertSame($listing->id, $deal->listing_id);
        $this->assertSame(2, Contact::query()->withoutGlobalScopes()->where('agency_id', $this->agency->id)->where('kind', 'vendor')->count());
        $this->assertNotNull(ListingOfferSettings::query()->where('listing_id', $listing->id)->value('vendor_contact_id'));

        $this->post('/agent/authorities/'.$a->id.'/price', ['price_low' => 950000, 'price_high' => 1100000])->assertSessionHasErrors('price_high');
        $this->post('/agent/authorities/'.$a->id.'/price', ['price_low' => 950000, 'price_high' => 1040000])->assertSessionHas('status');
        Notification::assertSentTo(new AnonymousNotifiable, AuthorityNotice::class, fn (AuthorityNotice $n, $c, $to) => $n->what === 'price' && $to->routes['mail'] === 'oscar@owner.test');
        $this->assertTrue(Document::query()->where('listing_id', $listing->id)->where('title', 'Estimated selling price update')->exists());
    }

    public function test_nsw_sends_the_guide_first_signs_a_business_day_later_and_holds_the_listing_through_cooling_off(): void
    {
        $deal = $this->deal('NSW', 'Northbay');
        $this->actingAs($this->sam)->post('/agent/pipeline/'.$deal->id.'/authority');
        $a = ListingAuthority::query()->sole();
        $this->put('/agent/authorities/'.$a->id, $this->fields(['price_high' => null]));
        $this->post('/agent/authorities/'.$a->id.'/send')->assertSessionHas('status');

        $a->refresh();
        $this->assertSame('guide_sent', $a->status);
        $this->assertNull($a->envelope_id);
        $this->assertSame('2027-03-02 09:00', $a->signing_opens_at?->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));
        Notification::assertSentTo(new AnonymousNotifiable, AuthorityNotice::class, fn (AuthorityNotice $n) => $n->what === 'guide' && $n->attachment !== null);

        $this->artisan('soldly:authorities:run')->expectsOutput('0 authorities sent for signing.');
        $this->travelTo(Carbon::parse('2027-03-02 09:05', 'Australia/Sydney'));
        $this->artisan('soldly:authorities:run')->expectsOutput('1 authorities sent for signing.');
        $this->assertSame('signing', $a->refresh()->status);

        // Approving the listing is blocked until it is signed, then until cooling-off ends.
        $listing = Listing::acrossAgencies()->findOrFail($a->listing_id);
        $listing->forceFill(['status' => ListingStatus::PendingApproval])->save();
        $review = ListingReview::query()->create(['listing_id' => $listing->id, 'agency_id' => $this->agency->id, 'status' => ReviewStatus::Pending, 'checks' => [], 'submitted_at' => now(), 'due_at' => now()->addDay()]);
        $this->assertBlocked($review, 'every owner has signed');
        $this->sign($a);
        $this->assertSame('2027-03-03 17:00', $a->refresh()->cooling_off_ends_at?->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));
        $this->assertBlocked($review->refresh(), 'cooling-off');
    }

    private function assertBlocked(ListingReview $review, string $words): void
    {
        try {
            app(ListingApprovals::class)->approve($review, $this->principal);
            $this->fail('The listing went live.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($words, (string) collect($e->errors())->flatten()->first());
        }
    }

    public function test_queensland_caps_exclusive_authorities_and_agencies_can_upload_their_own_form_and_keep_a_register(): void
    {
        $deal = $this->deal('QLD', 'Palmview');
        $this->actingAs($this->sam)->post('/agent/pipeline/'.$deal->id.'/authority');
        $a = ListingAuthority::query()->sole();
        $this->put('/agent/authorities/'.$a->id, $this->fields(['ends_on' => '2027-06-30']));
        $this->assertContains('In Queensland a sole or exclusive appointment can run for at most 90 days.', app(Authorities::class)->problems($a->refresh()));
        $this->post('/agent/authorities/'.$a->id.'/send')->assertSessionHasErrors('authority');

        $this->put('/agent/authorities/'.$a->id, $this->fields(['form' => 'upload']));
        $this->post('/agent/authorities/'.$a->id.'/upload', ['file' => UploadedFile::fake()->createWithContent('form6.pdf', (new TextReport('Form 6'))->title('Form 6')->line('Appointment')->output())])->assertSessionHas('status');
        $this->post('/agent/authorities/'.$a->id.'/send')->assertSessionHas('status');
        $this->assertSame('signing', $a->refresh()->status);
        $this->sign($a);

        $this->travel(80)->days();
        $this->artisan('soldly:authorities:run');
        Notification::assertSentTo($this->sam, AuthorityNotice::class, fn (AuthorityNotice $n) => $n->what === 'expiring');
        $this->actingAs($this->principal)->get('/agency/authorities')->assertInertia(fn (AssertableInertia $p) => $p->component('pipeline/authorities')->where('rows.0.ending_soon', true));
        $this->get('/agency/authorities?format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get('/agency')->assertInertia(fn (AssertableInertia $p) => $p->where('actions', fn ($x) => collect($x)->contains(fn ($y) => $y['key'] === 'authority-'.$a->id)));
    }
}
