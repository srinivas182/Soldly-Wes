<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Inspections;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Notifications\LeadAssigned;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Offer\Offers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Sprint 23.2: one email per lead (AO-03), and leads named for what happened (AO-04).
 */
class OneEmailPerLeadTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 1 March 2027, 10am in Melbourne: business hours.
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Melbourne'));
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active, 'licence_state' => 'VIC']);
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Tia Agent']);
        $this->listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->sam->id, 'state' => 'VIC',
            'status' => ListingStatus::Active, 'listed_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_enquiry_sends_the_agent_one_email_that_says_why_and_by_when(): void
    {
        app(ListingEnquiries::class)->receive($this->listing, ['name' => 'Mia Thompson', 'email' => 'mia@example.com', 'message' => 'Still available?']);

        Notification::assertSentToTimes($this->sam, ListingEnquiryReceived::class, 1);
        Notification::assertNotSentTo($this->sam, LeadAssigned::class);
        Notification::assertSentTo($this->sam, ListingEnquiryReceived::class, function (ListingEnquiryReceived $n) {
            $lines = implode(' ', $n->toMail($this->sam)->introLines);

            return str_contains($lines, 'Why you: Sam Agent is the listing agent.') && str_contains($lines, 'Please reply by 10:15am Mon 1 Mar');
        });
        $this->assertSame('storefront', LeadAssignment::query()->sole()->source);
    }

    public function test_an_offer_taken_by_phone_sends_the_team_no_lead_email_and_is_named_an_offer(): void
    {
        app(Offers::class)->submit($this->listing, ['price' => 820000], ['name' => 'Mia Thompson', 'email' => 'mia@example.com', 'phone' => '0412 345 678'], 'phone', $this->sam);

        Notification::assertNotSentTo($this->sam, LeadAssigned::class);
        $this->assertSame('offer', LeadAssignment::query()->sole()->source);

        // Nothing to answer yet, so it isn't in "Needs a reply" (Sprint 24.1); and the Inbox shows the
        // team note rather than an empty "You:".
        $this->actingAs($this->sam)->get('/agent/inbox')->assertInertia(fn ($p) => $p->where('counts.open', 0));
        $this->get('/agent/inbox?status=all')->assertInertia(fn ($p) => $p
            ->where('conversations.0.from', 'note')
            ->where('conversations.0.snippet', fn ($s) => str_starts_with((string) $s, 'Offer entered by Sam Agent')));
    }

    public function test_an_inspection_booking_is_named_as_one_and_a_lead_that_moves_on_still_emails(): void
    {
        $inspection = $this->listing->inspections()->create(['type' => InspectionType::OpenHome, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(30)]);
        app(Inspections::class)->book($inspection, ['name' => 'Leo Park', 'email' => 'leo@example.com', 'phone' => '0412 999 888']);

        Notification::assertSentTo($this->sam, LeadAssigned::class, fn (LeadAssigned $n) => $n->source === 'Inspection booking');

        // Sam doesn't reply in time: the lead moves on, and whoever gets it is emailed.
        $conversation = Conversation::query()->sole();
        $conversation->forceFill(['status' => 'open'])->save();
        $this->travel(16)->minutes();
        $this->artisan('soldly:leads:run')->assertSuccessful();
        $next = User::query()->findOrFail($conversation->refresh()->assigned_to);
        $this->assertNotSame($this->sam->id, $next->id);
        Notification::assertSentTo($next, LeadAssigned::class);
    }
}
