<?php

namespace Tests\Feature\Inspection;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Inspections;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 47.2: booking, asking and coming are all one lead per buyer per listing, with the agent kept; agent activity. */
class BuyerLeadsFromInspectionsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $wes;

    private User $amani;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test']);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Http::fake();
        $this->agency = Agency::factory()->create(['name' => 'NorthBank']);
        $this->wes = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Wes Agent']);
        $this->amani = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Amani Agent']);
        $this->listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->wes->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3)]);
    }

    public function test_a_booking_is_a_lead_credited_to_the_host_and_the_visit_moves_it_on(): void
    {
        $open = Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'host_user_id' => $this->amani->id]);
        $inspections = app(Inspections::class);
        $inspections->book($open, ['name' => 'Srini Buyer', 'email' => 'srini@buyer.test', 'people' => 2]);
        $inspections->book($open, ['name' => 'Srini Buyer', 'email' => 'srini@buyer.test']); // booking again: still one lead
        $lead = Enquiry::query()->sole();
        $this->assertSame([EnquirySource::OpenInspection, EnquiryStatus::Replied, 'booked', $this->amani->id], [$lead->source, $lead->status, $lead->meta['stage'], $lead->assigned_to]);
        $this->assertStringStartsWith('Booked a place at an open home', (string) $lead->message);

        // On the day, Wes signs them in: same lead, now attended, still credited to Amani who hosted.
        $this->travelTo($open->starts_at->copy()->addMinutes(5));
        $inspections->checkIn($open, ['name' => 'Srini Buyer', 'email' => 'srini@buyer.test'], 'host', $this->wes->id);
        $lead->refresh();
        $this->assertSame(1, Enquiry::query()->count());
        $this->assertSame(['attended', 1, $this->wes->id, $this->amani->id], [$lead->meta['stage'], $lead->meta['visits'], $lead->meta['registered_by'], $lead->assigned_to]);
        $this->assertStringStartsWith('Came to an open home', (string) $lead->message);
    }

    public function test_a_private_request_is_a_lead_waiting_for_an_answer_until_a_time_is_given(): void
    {
        $request = app(Inspections::class)->requestPrivate($this->listing, ['name' => 'Ana Buyer', 'email' => 'ana@buyer.test', 'phone' => '0412 000 111', 'preferred_times' => 'Sat morning']);
        $lead = Enquiry::query()->sole();
        $this->assertSame([EnquirySource::PrivateInspection, EnquiryStatus::New, 'requested', $this->wes->id], [$lead->source, $lead->status, $lead->meta['stage'], $lead->assigned_to]);
        $this->assertNull($lead->first_replied_at);

        app(Inspections::class)->acceptRequest($request->refresh(), now()->addDays(2), now()->addDays(2)->addMinutes(30), $this->wes);
        $lead->refresh();
        $this->assertSame([EnquiryStatus::Replied, 'booked'], [$lead->status, $lead->meta['stage']]);
        $this->assertNotNull($lead->first_replied_at);
        $this->assertSame(1, Enquiry::query()->count());
    }

    public function test_principals_see_what_each_agent_brings_in(): void
    {
        $past = Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->subHour(), 'ends_at' => now()->subMinutes(30), 'host_user_id' => $this->wes->id]);
        $this->travelTo($past->starts_at->copy()->addMinutes(5));
        app(Inspections::class)->checkIn($past, ['name' => 'Ben Buyer', 'email' => 'ben@buyer.test'], 'host', $this->amani->id);
        app(Inspections::class)->checkIn($past, ['name' => 'Cat Buyer', 'email' => 'cat@buyer.test'], 'qr', null);
        $this->travelBack();

        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->actingAs($principal)->get('/agency/agent-activity?days=7')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('leads/agent-activity')->where('days', 7)
            ->where('agents', fn ($rows) => collect($rows)->firstWhere('name', 'Wes Agent')['opens'] === 1
                && collect($rows)->firstWhere('name', 'Amani Agent')['signed_in'] === 1
                && collect($rows)->firstWhere('name', 'Wes Agent')['enquiries'] === 1 // Cat, signed in with no agent: the listing agent
                && collect($rows)->firstWhere('name', 'Amani Agent')['enquiries'] === 1
                && collect($rows)->firstWhere('name', 'Amani Agent')['avg_score'] === 15)); // came once: 15 (Sprint 47.3)
        $this->get('/agency/agent-activity?days=12')->assertInertia(fn (AssertableInertia $p) => $p->where('days', 30)); // unknown period: 30 days
        $this->actingAs($this->wes)->get('/agency/agent-activity')->assertForbidden();
    }
}
