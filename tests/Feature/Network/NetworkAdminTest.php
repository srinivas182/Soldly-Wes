<?php

namespace Tests\Feature\Network;

use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Import\ListingImport;
use App\Domain\Listing\Import\ListingImportItem;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\Prospect;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\NetworkMembers;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 18.6: recruiting, onboarding, compliance, performance, fees and offboarding. */
class NetworkAdminTest extends TestCase
{
    use MakesNetworks, RefreshDatabase;

    private const APP = 'http://localhost';

    private const SITE = 'http://harbour.stores.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->makeNetwork();
    }

    private function member(User $user): NetworkMember
    {
        return NetworkMember::query()->where('user_id', $user->id)->sole();
    }

    public function test_recruiting_follows_a_prospect_from_lead_to_joined(): void
    {
        $this->actingAs($this->principal)->post(self::APP.'/agency/network/prospects', ['name' => 'Rae Recruit', 'email' => 'Rae@Example.test', 'current_agency' => 'Big Realty',
            'source' => 'event'])->assertSessionHasNoErrors();
        $prospect = Prospect::query()->sole();
        $this->actingAs($this->principal)->post(self::APP."/agency/network/prospects/{$prospect->id}/invite")->assertSessionHasNoErrors();
        $this->assertSame('invited', $prospect->refresh()->stage);
        Notification::assertSentOnDemand(NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'prospect_invited' && str_contains((string) $n->url, '/join-our-network'));

        auth()->logout();
        $this->post(self::SITE.'/join-our-network', ['membership_type_id' => $this->memberType->id, 'name' => 'Rae Recruit', 'email' => 'rae@example.test', 'mobile' => '0400 222 333',
            'state' => 'NSW', 'licence_basis' => 'own', 'licence_kind' => 'Class 2 licence', 'licence_number' => '2033', 'licence_expires_at' => now()->addYear()->toDateString(),
            'agree' => true])->assertSessionHasNoErrors();
        $this->assertSame('applied', $prospect->refresh()->stage);

        $member = NetworkMember::query()->where('email', 'rae@example.test')->sole();
        $user = User::factory()->create(['email' => 'rae@example.test', 'name' => 'Rae Recruit']);
        $member->forceFill(['user_id' => $user->id, 'status' => 'approved'])->save();
        app(NetworkMembers::class)->activate($member);
        $this->assertSame('joined', $prospect->refresh()->stage);

        $this->actingAs($this->principal)->get(self::APP.'/agency/network/recruiting')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/network-recruiting')
            ->where('prospects.0.stage', 'joined')->where('join_url', self::SITE.'/join-our-network'));
    }

    public function test_agents_from_an_import_are_invited_and_their_listings_follow_them(): void
    {
        $import = ListingImport::query()->create(['agency_id' => $this->agency->id, 'created_by' => $this->principal->id, 'source_name' => 'mantis-export.xml', 'file_path' => 'x.xml',
            'status' => 'done', 'preview' => ['rows' => [], 'agents' => [['key' => 'ivy@example.test', 'name' => 'Ivy Import', 'email' => 'ivy@example.test', 'match' => null],
                ['key' => 'no email', 'name' => 'No Email', 'email' => null, 'match' => null]]]]);
        $listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => null, 'status' => ListingStatus::Draft]);
        ListingImportItem::query()->create(['listing_import_id' => $import->id, 'listing_id' => $listing->id, 'unique_id' => 'MANTIS-1', 'action' => 'created', 'agent_key' => 'ivy@example.test']);

        $this->actingAs($this->principal)->get(self::APP.'/agency/network/recruiting')->assertInertia(fn (AssertableInertia $page) => $page->where('imports.0.unmatched', 1));
        $this->actingAs($this->principal)->post(self::APP."/agency/network/prospects/import/{$import->id}")->assertSessionHas('status', fn (string $s) => str_contains($s, 'Invited 1 agents'));
        $this->actingAs($this->principal)->post(self::APP."/agency/network/prospects/import/{$import->id}")->assertSessionHas('status', fn (string $s) => str_contains($s, 'Invited 0 agents')); // once
        $this->assertSame(['Ivy Import', 'import', 'invited'], [Prospect::query()->sole()->name, Prospect::query()->sole()->source, Prospect::query()->sole()->stage]);

        $ivy = User::factory()->create(['email' => 'ivy@example.test', 'name' => 'Ivy Import']);
        $member = NetworkMember::query()->create(['agency_id' => $this->agency->id, 'membership_type_id' => $this->memberType->id, 'status' => 'approved', 'name' => 'Ivy Import',
            'email' => 'ivy@example.test', 'state' => 'NSW', 'licence_basis' => 'own', 'licence_kind' => 'Class 2 licence', 'licence_number' => '1', 'licence_expires_at' => now()->addYear()->toDateString()]);
        $member->forceFill(['user_id' => $ivy->id])->save();
        app(NetworkMembers::class)->activate($member);
        $this->assertSame($ivy->id, $listing->refresh()->lead_agent_id);
        Notification::assertSentTo($ivy, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'imported_listings');
    }

    public function test_compliance_shows_licences_insurance_cpd_and_onboarding(): void
    {
        $jane = $this->activeAgent('Jane Smith');
        $this->member($jane)->forceFill(['licence_expires_at' => now()->addDays(20)->toDateString(), 'pi_insurer' => 'Safe Insure', 'pi_expires_at' => now()->addDays(25)->toDateString()])->save();

        $this->actingAs($this->principal)->get(self::APP.'/agency/network/compliance')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/network-compliance')
            ->where('rows.0.issues', ['Licence expires in 20 days', 'Insurance expires in 25 days', 'CPD 0 of 12 points'])
            ->where('rows.0.onboarding.4.done', false));
        $member = $this->member($jane);
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/cpd", ['points' => 12])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/training", ['done' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->get(self::APP.'/agency/network/compliance')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.0.issues', ['Licence expires in 20 days', 'Insurance expires in 25 days'])->where('rows.0.onboarding.4.done', true));
        $csv = $this->actingAs($this->principal)->get(self::APP.'/agency/network/compliance.csv')->assertOk()->getContent();
        $this->assertStringContainsString('Jane Smith', (string) $csv);

        $this->artisan('soldly:network:licences');
        $this->artisan('soldly:network:licences'); // once only
        Notification::assertSentToTimes($jane, NetworkNotice::class, 1 + 2); // joined, licence reminder, insurance reminder
        Notification::assertSentTo($jane, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'insurance_expiring');

        $this->actingAs($jane)->get(self::APP.'/agency/network/compliance')->assertForbidden(); // agents can't
    }

    public function test_performance_fees_and_offboarding_move_the_agents_work_on(): void
    {
        $jane = $this->activeAgent('Jane Smith');
        $tom = $this->activeAgent('Tom Agent');
        $seller = User::factory()->create();
        $live = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $jane->id, 'status' => ListingStatus::Active, 'seller_id' => $seller->id]);
        $soldListing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $jane->id, 'status' => ListingStatus::Sold, 'listed_at' => now()->subDays(40), 'sold_at' => now()->subDays(10)]);
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $jane->id, 'name' => 'V', 'address' => '1 St', 'source' => 'manual', 'stage' => 'new']);
        $deal->forceFill(['created_at' => now()->subHours(2), 'first_contacted_at' => now()->subHour()])->save();
        $contact = Contact::query()->create(['agency_id' => $this->agency->id, 'owner_user_id' => $jane->id, 'name' => 'Cleo', 'email' => 'cleo@example.test', 'kind' => 'buyer']);
        $referral = Referral::query()->create(['agency_id' => $this->agency->id, 'kind' => 'buyer', 'receiver_user_id' => $jane->id, 'client_name' => 'Bo', 'status' => 'accepted']);
        $this->member($tom)->forceFill(['subscription_status' => 'past_due'])->save();
        $this->memberType->update(['monthly_fee_cents' => 9900]);
        $this->member($jane)->forceFill(['subscription_status' => 'active'])->save();

        $this->actingAs($this->principal)->get(self::APP.'/agency/network/performance')->assertInertia(fn (AssertableInertia $page) => $page->component('areas/agency/network-performance')
            ->where('agents.0.name', 'Jane Smith')->where('agents.0.live', 1)->where('agents.0.sold', 1)->where('agents.0.median_days', 30)->where('agents.0.response_minutes', 60)
            ->where('agents.0.referrals_received', 1)->where('fees.monthly_cents', 9900)->where('fees.overdue.0.name', 'Tom Agent'));

        $member = $this->member($jane);
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/offboard", ['to_user_id' => $tom->id])->assertSessionHasErrors('confirm');
        $this->actingAs($this->principal)->post(self::APP."/agency/network/members/{$member->id}/offboard", ['to_user_id' => $tom->id, 'confirm' => true])
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'Moved 1 listings, 1 deals, 1 contacts and 1 referrals'));
        $this->assertSame([$tom->id, $jane->id, $tom->id, $tom->id, $tom->id], [$live->refresh()->lead_agent_id, $soldListing->refresh()->lead_agent_id, $deal->refresh()->agent_id,
            $contact->refresh()->owner_user_id, $referral->refresh()->receiver_user_id]);
        $this->assertSame('left', $member->refresh()->status);
        Notification::assertSentTo($seller, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'agent_changed');
        Notification::assertSentTo($tom, NetworkNotice::class, fn (NetworkNotice $n) => $n->kind === 'work_moved');
    }
}
