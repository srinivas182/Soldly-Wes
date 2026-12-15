<?php

namespace Tests\Feature\Inspection;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 45.2: every open-home and private-inspection attendee is an enquiry on the listing, credited to the agent who met them. */
class AttendeeEnquiriesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $wes;

    private User $amani;

    private Listing $listing;

    private Inspection $open;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'NorthBank']);
        $this->wes = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Wes Agent']);
        $this->amani = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Amani Agent']);
        $this->listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->wes->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3)]);
        $this->open = Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(20), 'host_user_id' => $this->wes->id]);
    }

    private function token(): string
    {
        return app(Inspections::class)->ensureCheckinToken($this->listing);
    }

    public function test_two_agents_at_one_open_each_get_credit_and_every_attendee_is_an_enquiry(): void
    {
        $wesCode = Inspections::agentCode($this->listing, $this->wes->id);
        $amaniCode = Inspections::agentCode($this->listing, $this->amani->id);

        $this->get('/check-in/'.$this->token().'?a='.$amaniCode)->assertInertia(fn (AssertableInertia $p) => $p->where('agent', 'Amani Agent'));
        $this->post('/check-in/'.$this->token().'?a='.$amaniCode, ['name' => 'Srini Buyer', 'phone' => '0412 345 678'])->assertSessionHas('status');
        $this->post('/check-in/'.$this->token().'?a='.$wesCode, ['name' => 'Parul Buyer', 'email' => 'parul@buyer.test'])->assertSessionHas('status');
        // Wes signs someone in by typing them in on his phone.
        $this->actingAs($this->wes)->post("/agent/inspections/{$this->open->id}/check-in", ['name' => 'Amani Buyer', 'email' => 'amani@buyer.test'])->assertSessionHas('status');

        $srini = Enquiry::query()->where('name', 'Srini Buyer')->sole();
        $this->assertSame([EnquirySource::OpenInspection, $this->amani->id, $this->listing->id], [$srini->source, $srini->assigned_to, $srini->listing_id]);
        $this->assertSame('Open inspection attendee', $srini->source->label());
        $this->assertSame($this->wes->id, Enquiry::query()->where('name', 'Parul Buyer')->sole()->assigned_to);
        $this->assertSame($this->wes->id, InspectionAttendance::query()->whereHas('contact', fn ($q) => $q->where('email', 'amani@buyer.test'))->sole()->registered_by);
        $this->assertSame(3, Enquiry::query()->where('listing_id', $this->listing->id)->count());
        $this->assertNotNull($srini->first_replied_at, 'met in person, so not waiting for a reply');

        $this->actingAs($this->amani)->get('/agent/inspections')->assertInertia(fn (AssertableInertia $p) => $p->where('helping.0.id', $this->open->id));
        $srinisVisit = InspectionAttendance::query()->where('enquiry_id', $srini->id)->sole();
        $this->actingAs($this->amani)->patch("/agent/inspection-attendances/{$srinisVisit->id}", ['interest' => 'hot', 'notes' => 'Liked the backyard'])->assertRedirect();
        $this->assertSame('hot', $srinisVisit->refresh()->interest);
        $this->actingAs($this->amani)->get("/agent/inspections/{$this->open->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('checkinUrl', fn (string $u) => str_ends_with($u, '?a='.$amaniCode))
            ->where('attendees', fn ($a) => collect($a)->firstWhere('name', 'Srini Buyer')['agent'] === 'Amani Agent'));
    }

    public function test_a_repeat_visit_updates_the_same_enquiry_and_a_private_inspection_is_labelled(): void
    {
        $this->post('/check-in/'.$this->token(), ['name' => 'Srini Buyer', 'phone' => '0412 345 678']);
        $this->travel(2)->days();
        $private = Inspection::query()->create(['listing_id' => $this->listing->id, 'type' => InspectionType::Private, 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addMinutes(10)]);
        app(Inspections::class)->checkIn($private, ['name' => 'Srini Buyer', 'phone' => '0412 345 678'], 'host', $this->wes->id);

        $enquiry = Enquiry::query()->sole();
        $this->assertSame(2, $enquiry->meta['visits']);
        $this->assertSame(EnquirySource::OpenInspection, $enquiry->source, 'the first visit names it');
        $this->assertSame($this->wes->id, $enquiry->assigned_to, 'no agent on the first scan: the listing agent');

        $other = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->wes->id]);
        $p2 = Inspection::query()->create(['listing_id' => $other->id, 'type' => InspectionType::Private, 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addMinutes(10)]);
        app(Inspections::class)->checkIn($p2, ['name' => 'Srini Buyer', 'phone' => '0412 345 678'], 'host', $this->amani->id);
        $this->assertSame(EnquirySource::PrivateInspection, Enquiry::query()->where('listing_id', $other->id)->sole()->source);
    }

    public function test_a_forged_or_outside_agent_code_gives_no_credit(): void
    {
        $outsider = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Agent)->create();
        $this->post('/check-in/'.$this->token().'?a='.$this->amani->id.'-000000000000', ['name' => 'X Buyer', 'email' => 'x@buyer.test']);
        $this->post('/check-in/'.$this->token().'?a='.Inspections::agentCode($this->listing, $outsider->id), ['name' => 'Y Buyer', 'email' => 'y@buyer.test']);

        $this->assertSame([null, null], InspectionAttendance::query()->orderBy('id')->pluck('registered_by')->all());
        $this->assertSame([$this->wes->id, $this->wes->id], Enquiry::query()->orderBy('id')->pluck('assigned_to')->all(), 'falls back to the listing agent');
    }
}
