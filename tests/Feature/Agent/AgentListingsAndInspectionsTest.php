<?php

namespace Tests\Feature\Agent;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Campaigns\Campaigns;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\SocialAccount;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Proposals\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 24.2, from the agent manual: listings, inspections, proposals and campaigns.
 */
class AgentListingsAndInspectionsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private User $aisha;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['status' => AgencyStatus::Active, 'licence_state' => 'QLD']);
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Reid']);
        $this->aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Aisha Patel']);
    }

    private function listing(User $agent, ListingStatus $status = ListingStatus::Active): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $agent->id, 'state' => 'QLD', 'status' => $status, 'listed_at' => now()->subDays(3)]);
    }

    public function test_agents_edit_the_listings_they_lead_and_only_those(): void
    {
        $mine = $this->listing($this->sam);
        $hers = $this->listing($this->aisha);

        $this->actingAs($this->sam)->get("/agent/listings/{$mine->public_id}/edit")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('listing/studio')->where('area', 'agent')->where('canEdit', true));
        $this->patchJson("/agent/listings/{$mine->public_id}", ['headline' => 'Sunny family home by the park'])->assertOk();
        $this->assertSame('Sunny family home by the park', $mine->refresh()->headline);
        $this->post("/agent/listings/{$mine->public_id}/status", ['status' => 'under_offer'])->assertRedirect();
        $this->assertSame(ListingStatus::UnderOffer, $mine->refresh()->status);

        $this->get("/agent/listings/{$hers->public_id}/edit")->assertNotFound();
        $this->patchJson("/agent/listings/{$hers->public_id}", ['headline' => 'x'])->assertNotFound();
        // Sold listings are closed for everyone.
        $sold = $this->listing($this->sam, ListingStatus::Sold);
        $this->patchJson("/agent/listings/{$sold->public_id}", ['headline' => 'x'])->assertForbidden();
    }

    public function test_the_authority_starts_from_a_draft_proposal_and_can_copy_it_later(): void
    {
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'manual',
            'email' => 'kim@example.com', 'phone' => '0412 555 200', 'expected_price' => 980000]);
        $proposal = Proposal::query()->create(['agency_id' => $this->agency->id, 'pipeline_deal_id' => $deal->id, 'agent_id' => $this->sam->id, 'status' => 'draft', 'token_hash' => hash('sha256', 'manual-test'), 'token_encrypted' => encrypt('manual-test'),
            'method_of_sale' => 'private_treaty', 'price_low' => 930000, 'price_high' => 1020000, 'commission_percent' => 2.2,
            'comparables' => [['address' => '8 Robin Ct', 'price' => 965000, 'sold' => '2026-10-24']], 'marketing' => [['item' => 'Photography', 'cost' => 450]]]);

        $this->actingAs($this->sam)->post("/agent/pipeline/{$deal->id}/authority")->assertRedirect();
        $authority = DB::table('listing_authorities')->first();
        $this->assertNotNull($authority);
        $this->assertSame(930000, (int) $authority->price_low);
        $this->assertSame(1020000, (int) $authority->price_high);

        $proposal->forceFill(['price_low' => 950000, 'price_high' => 1040000])->save();
        $this->get("/agent/authorities/{$authority->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('can_copy_proposal', true));
        $this->post("/agent/authorities/{$authority->id}/from-proposal")->assertSessionHas('status');
        $this->assertSame(950000, (int) DB::table('listing_authorities')->value('price_low'));
    }

    public function test_the_vendor_report_preview_includes_today(): void
    {
        $listing = $this->listing($this->sam);
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Ava Brown', 'email' => 'ava@example.com', 'message' => 'Private inspection on Thursday?']);

        $this->actingAs($this->sam)->get("/agent/listings/{$listing->public_id}/vendor-report")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('preview.soldly_enquiries', 1));
    }

    public function test_marking_a_buyer_came_counts_them_as_an_attendee(): void
    {
        $listing = $this->listing($this->sam);
        $inspection = $listing->inspections()->create(['type' => InspectionType::OpenHome, 'starts_at' => now()->addHour(), 'ends_at' => now()->addMinutes(90), 'host_user_id' => $this->sam->id]);
        app(Inspections::class)->book($inspection->refresh(), ['name' => 'Mia Lopez', 'email' => 'mia@example.com', 'phone' => '0412 555 101']);
        $this->travel(2)->hours(); // after the open home
        $booking = InspectionBooking::query()->sole();

        $this->actingAs($this->sam)->patch("/agent/inspection-bookings/{$booking->id}", ['status' => 'attended'])->assertRedirect();
        $this->assertSame('marked', InspectionAttendance::query()->sole()->method);
        $this->get("/agent/inspections/{$inspection->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('attendees', 1));

        $this->patch("/agent/inspection-bookings/{$booking->id}", ['status' => 'booked']);
        $this->assertSame(0, InspectionAttendance::query()->count());
    }

    public function test_a_campaign_is_only_made_when_it_has_somewhere_to_go(): void
    {
        $listing = $this->listing($this->sam);
        DB::table('campaign_settings')->insert(['agency_id' => $this->agency->id, 'moment' => 'open_home', 'approval' => 'agent', 'channels' => json_encode(['facebook', 'instagram']),
            'audience' => json_encode(['groups' => ['buyers'], 'nearby' => false]), 'send_hour' => 10, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull(app(Campaigns::class)->happened($listing, 'open_home'));
        $this->assertSame(0, Campaign::query()->count());

        SocialAccount::query()->create(['agency_id' => $this->agency->id, 'provider' => 'facebook', 'external_id' => 'fb-page', 'name' => 'Northbank', 'token' => 'tok']);
        $this->assertNotNull(app(Campaigns::class)->happened($listing, 'open_home'));
    }
}
