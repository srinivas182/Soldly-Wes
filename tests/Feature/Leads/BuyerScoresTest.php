<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\AttendeeNotes;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Leads\BuyerScores;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 47.3: a likelihood score from 0 to 100 for each buyer and listing, with the reasons. */
class BuyerScoresTest extends TestCase
{
    use RefreshDatabase;

    private Listing $listing;

    private User $wes;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inbox.inbound_domain' => 'in.soldly.test']);
        Notification::fake();
        Http::fake();
        $agency = Agency::factory()->create();
        $this->wes = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->listing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $this->wes->id, 'status' => ListingStatus::Active]);
    }

    private function open(int $daysAgo = 0, InspectionType $type = InspectionType::OpenHome): Inspection
    {
        return Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => $type, 'starts_at' => now()->subDays($daysAgo)->subMinutes(10), 'ends_at' => now()->subDays($daysAgo)->addMinutes(20), 'host_user_id' => $this->wes->id]);
    }

    /** @return list<string> */
    private function keys(Enquiry $e): array
    {
        return array_column($e->score_reasons ?? [], 'key');
    }

    public function test_visits_feedback_tags_and_the_agents_mark_add_up_with_the_reasons_shown(): void
    {
        $inspections = app(Inspections::class);
        $first = $inspections->checkIn($this->open(), ['name' => 'Ana Buyer', 'email' => 'ana@buyer.test'], 'qr');
        $lead = Enquiry::query()->sole();
        $this->assertSame([15, 'cold', ['attended']], [$lead->score, $lead->score_band, $this->keys($lead)]);

        // She comes back to a private inspection, loves it, says the price is about right and asks for the contract.
        $private = $inspections->checkIn($this->open(0, InspectionType::Private), ['name' => 'Ana Buyer', 'email' => 'ana@buyer.test'], 'host', $this->wes->id);
        $inspections->feedback($private, ['opinion' => 'love', 'price' => 'about_right', 'wants_contract' => true]);
        $lead->refresh();
        // 15 came + 20 back + 15 private + 15 loved + 10 price + 15 contract; the "hot" her feedback set isn't counted twice.
        $this->assertSame(90, $lead->score);
        $this->assertSame('hot', $lead->score_band);
        $this->assertNotContains('hot', $this->keys($lead));

        // The agent's own tags count: needs to sell first.
        $first->forceFill(['tags' => ['needs_to_sell']])->save();
        app(AttendeeNotes::class)->sync($first);
        $this->assertSame(80, $lead->fresh()?->score);
        $this->assertContains('Needs to sell first', array_column($lead->fresh()?->score_reasons ?? [], 'label'));

        // An offer says it all.
        Offer::query()->create(['token' => Str::random(40), 'listing_id' => $this->listing->id, 'agency_id' => $this->listing->agency_id, 'contact_id' => $first->contact_id, 'status' => 'submitted']);
        app(BuyerScores::class)->rescore($lead);
        $this->assertSame([100, 'offer'], [$lead->score, $this->keys($lead)[0]]);
    }

    public function test_an_agents_cold_mark_counts_and_quiet_buyers_drift_down(): void
    {
        $attendance = app(Inspections::class)->checkIn($this->open(), ['name' => 'Ben Buyer', 'email' => 'ben@buyer.test'], 'qr');
        $attendance->forceFill(['interest' => 'cold', 'tags' => ['just_looking']])->save();
        app(AttendeeNotes::class)->sync($attendance);
        $this->assertSame(0, Enquiry::query()->sole()->score); // 15 − 10 − 15, never below 0

        $this->travel(40)->days();
        $attendance->forceFill(['interest' => 'hot', 'tags' => ['pre_approved']])->save();
        app(AttendeeNotes::class)->sync($attendance);
        $lead = Enquiry::query()->sole();
        $this->assertSame(15 + 15 + 15 - 19, $lead->score); // 40 days, 19 past the 21 quiet days
        $this->assertContains('quiet', $this->keys($lead));

        $this->travel(60)->days();
        $this->artisan('soldly:leads:score')->expectsOutputToContain('Scored 1 buyer leads.')->assertSuccessful();
        $this->assertSame(25, $lead->fresh()?->score); // the drop stops at 20
    }

    public function test_a_plain_enquiry_and_a_booking_score_too(): void
    {
        $enquiry = Enquiry::query()->create(['listing_id' => $this->listing->id, 'agency_id' => $this->listing->agency_id, 'source' => 'storefront', 'status' => 'new', 'name' => 'Cat', 'email' => 'cat@buyer.test', 'received_at' => now()]);
        $this->assertSame([10, ['enquired']], [app(BuyerScores::class)->score($enquiry)['score'], array_column(app(BuyerScores::class)->score($enquiry)['reasons'], 'key')]);

        $future = Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'host_user_id' => $this->wes->id]);
        app(Inspections::class)->book($future, ['name' => 'Cat', 'email' => 'cat@buyer.test']);
        // Her own enquiry now knows she booked, through her email.
        $this->assertSame(['booked'], array_column(app(BuyerScores::class)->score($enquiry->refresh())['reasons'], 'key'));
        $this->assertSame(0, InspectionAttendance::query()->count()); // nothing attended yet
    }
}
