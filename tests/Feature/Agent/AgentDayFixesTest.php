<?php

namespace Tests\Feature\Agent;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Demo\DemoHttpGuard;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Inspections;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 24.1, from the agent manual: My day and the Inbox.
 */
class AgentDayFixesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private User $aisha;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 1 March 2027, 10am in Brisbane: business hours.
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Brisbane'));
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['status' => AgencyStatus::Active, 'licence_state' => 'QLD']);
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Reid']);
        $this->aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Aisha Patel']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function listing(User $agent): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $agent->id, 'state' => 'QLD', 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3)]);
    }

    public function test_the_pipeline_offers_only_seller_prospect_sources(): void
    {
        $this->actingAs($this->sam)->get('/agent/pipeline')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sources', fn ($s) => collect($s)->keys()->all() === ['portal', 'storefront', 'appraisal_request', 'full_service', 'manual', 'services_view'])); // verified sellers (Sprint 35.6)
        $this->get('/agent/pipeline?source=offer')->assertSessionHasErrors('source');
    }

    public function test_a_booking_needs_no_reply_and_its_lead_does_not_move_until_the_buyer_writes(): void
    {
        $listing = $this->listing($this->sam);
        $inspection = $listing->inspections()->create(['type' => InspectionType::OpenHome, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addMinutes(30)]);
        app(Inspections::class)->book($inspection, ['name' => 'Leo Park', 'email' => 'leo@example.com', 'phone' => '0412 999 888']);

        $conversation = Conversation::query()->sole();
        $this->assertSame('waiting', $conversation->status);
        $this->actingAs($this->sam)->get('/agent/inbox')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.open', 0));

        // Nobody needed to reply, so the lead stays with Sam.
        $this->travel(20)->minutes();
        $this->artisan('soldly:leads:run')->assertSuccessful();
        $this->assertSame($this->sam->id, $conversation->refresh()->assigned_to);

        // Two days later Leo asks a question: Sam gets the full reply time from then.
        $this->travel(2)->days();
        app(Inbox::class)->receive($conversation, 'Is there parking nearby?', 'email');
        $this->artisan('soldly:leads:run')->assertSuccessful();
        $this->assertSame($this->sam->id, $conversation->refresh()->assigned_to);
        $this->assertTrue(LeadAssignment::query()->sole()->due_at->isFuture());
        $this->get('/agent/inbox')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.open', 1));
    }

    public function test_my_day_shows_only_the_agents_own_inspections_in_the_propertys_time_zone(): void
    {
        $mine = $this->listing($this->sam);
        $hers = $this->listing($this->aisha);
        $mine->inspections()->create(['type' => InspectionType::OpenHome, 'starts_at' => now()->addHours(4), 'ends_at' => now()->addHours(4)->addMinutes(30), 'host_user_id' => $this->sam->id]);
        $hers->inspections()->create(['type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'host_user_id' => $this->aisha->id]);

        $this->actingAs($this->sam)->get('/agent')->assertInertia(fn (AssertableInertia $p) => $p
            ->has('inspections', 1)->where('inspections.0.tz', 'Australia/Brisbane')
            ->where('myDay.next_inspection.tz', 'Australia/Brisbane')
            ->where('myDay.timeline.0.tz', 'Australia/Brisbane')
            ->where('myDay.listings.0.tz', 'Australia/Brisbane'));
    }

    public function test_the_demo_returns_a_checkout_sessions_metadata_when_it_is_read_back(): void
    {
        $created = DemoHttpGuard::capture(new PsrRequest('POST', 'https://api.stripe.com/v1/checkout/sessions', ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['mode' => 'setup', 'metadata' => ['help_task_id' => 42]])));
        $id = json_decode((string) $created->getBody(), true)['id'];

        $read = json_decode((string) DemoHttpGuard::capture(new PsrRequest('GET', "https://api.stripe.com/v1/checkout/sessions/{$id}"))->getBody(), true);
        $this->assertSame('42', (string) $read['metadata']['help_task_id']);
    }
}
