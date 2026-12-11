<?php

namespace Tests\Feature\Inspection;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Models\InspectionRequest;
use App\Domain\Inspection\Notifications\AttendeeThanks;
use App\Domain\Inspection\Notifications\BookingConfirmed;
use App\Domain\Inspection\Notifications\HostSummary;
use App\Domain\Inspection\Notifications\InspectionUpdate;
use App\Domain\Inspection\Notifications\VendorReportShared;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Connectors\DomainConnector;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InspectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    private string $texts = '';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00', 'Australia/Sydney'));
        config([
            'inertia.ssr.enabled' => false, 'inbox.inbound_domain' => 'in.soldly.test', 'soldly.domains.house' => 'homes.soldly.test',
            'messaging.twilio.account_sid' => 'AC1', 'messaging.twilio.auth_token' => 'tok', 'messaging.twilio.sms_from' => '+61400000000',
        ]);
        Notification::fake();
        Http::fake(function (HttpRequest $r) {
            $this->texts .= ($r['Body'] ?? '')."\n";

            return Http::response(['sid' => 'SM'.uniqid(), 'status' => 'queued'], 201);
        });
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(3),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function openHome(string $date = '2026-12-12', string $start = '11:00', string $end = '11:30', array $extra = []): Inspection
    {
        $this->actingAs($this->seller)->post('/seller/inspections', ['listing' => $this->listing->public_id, 'date' => $date, 'start' => $start, 'end' => $end, ...$extra])->assertSessionHasNoErrors();

        return Inspection::query()->latest('id')->firstOrFail();
    }

    private function page(): string
    {
        return 'http://homes.soldly.test'.app(PublicListings::class)->path($this->listing);
    }

    private function book(Inspection $inspection, string $email = 'bea@buyer.test', int $people = 1): TestResponse
    {
        return $this->post($this->page().'/inspections/'.$inspection->id.'/book', ['name' => 'Bea Buyer', 'email' => $email, 'phone' => '0412 345 678', 'people' => $people]);
    }

    public function test_open_homes_are_scheduled_in_the_propertys_time_and_shown_to_buyers_and_portals(): void
    {
        $inspection = $this->openHome(extra: ['capacity' => 2]);
        $this->assertSame('2026-12-12 00:00', $inspection->starts_at->utc()->format('Y-m-d H:i')); // 11am Sydney (AEDT)
        $this->assertNotNull($this->listing->fresh()?->checkin_token);
        $this->assertNotNull($inspection->safety_token);

        $this->get($this->page())->assertInertia(fn (AssertableInertia $p) => $p
            ->where('listing.inspections.0.label', 'Sat 12 Dec, 11:00–11:30am')->where('listing.inspections.0.places_left', 2));

        $agencyListing = Listing::factory()->create(['agency_id' => Agency::factory()->create()->id, 'status' => ListingStatus::Active]);
        Inspection::query()->create(['listing_id' => $agencyListing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]);
        $payload = app(DomainConnector::class)->payload($agencyListing, new AgencyPortalAccount(['portal_agency_id' => '1']));
        $this->assertCount(1, $payload['inspectionDetails']['inspections']);

        $this->actingAs($this->seller)->post('/seller/inspections', ['listing' => $this->listing->public_id, 'date' => '2026-12-01', 'start' => '11:00', 'end' => '11:30'])->assertSessionHasErrors('starts_at');
        $other = User::factory()->create();
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $other->id]);
        $this->actingAs($other)->get('/seller/inspections/'.$inspection->id)->assertNotFound();
    }

    public function test_buyers_book_online_and_get_a_confirmation_calendar_file_and_cancel_link(): void
    {
        $inspection = $this->openHome(extra: ['capacity' => 2]);
        $this->book($inspection, people: 2)->assertSessionHas('status');

        $booking = InspectionBooking::query()->sole();
        $this->assertSame([2, 'booked'], [$booking->people, $booking->status]);
        Notification::assertSentOnDemand(BookingConfirmed::class, fn (BookingConfirmed $n, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === ['bea@buyer.test' => 'Bea Buyer']);
        $this->assertStringContainsString("You're booked to inspect 12 Harbour St", $this->texts);
        $this->assertStringContainsString('Booked into the inspection on Sat 12 Dec', (string) Conversation::query()->sole()->messages()->latest('id')->value('body'));

        $this->book($inspection, 'cal@buyer.test')->assertSessionHasErrors('inspection'); // full

        $ics = $this->get('/inspection-bookings/'.$booking->token.'.ics')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('DTSTART:20261212T000000Z', (string) $ics);
        $this->get('/inspection-bookings/'.$booking->token)->assertInertia(fn (AssertableInertia $p) => $p->component('inspection/booking')->where('status', 'booked'));
        $this->post('/inspection-bookings/'.$booking->token.'/cancel');
        $this->assertSame('cancelled', $booking->fresh()?->status);
        $this->assertSame(2, $inspection->fresh()?->placesLeft());
    }

    public function test_reminders_go_the_day_before_and_two_hours_before_and_changes_reach_everyone(): void
    {
        $inspection = $this->openHome();
        $this->book($inspection);
        $booking = InspectionBooking::query()->sole();

        $this->travelTo(Carbon::parse('2026-12-11 07:30', 'Australia/Sydney'));
        $this->artisan('soldly:inspections:run');
        Notification::assertNotSentTo(new AnonymousNotifiable, InspectionUpdate::class); // quiet hours: waits for 8am
        $this->assertNull($booking->fresh()?->reminded_day_at);
        $this->travelTo(Carbon::parse('2026-12-11 12:00', 'Australia/Sydney'));
        $this->artisan('soldly:inspections:run');
        $this->artisan('soldly:inspections:run');
        Notification::assertSentOnDemandTimes(InspectionUpdate::class, 1);
        Notification::assertSentOnDemand(InspectionUpdate::class, fn (InspectionUpdate $n) => $n->kind === 'reminder_day');

        $this->travelTo(Carbon::parse('2026-12-12 09:30', 'Australia/Sydney'));
        $this->artisan('soldly:inspections:run');
        Notification::assertSentOnDemand(InspectionUpdate::class, fn (InspectionUpdate $n) => $n->kind === 'reminder_soon');

        $this->actingAs($this->seller)->patch('/seller/inspections/'.$inspection->id, ['action' => 'late', 'minutes' => 15]);
        Notification::assertSentOnDemand(InspectionUpdate::class, fn (InspectionUpdate $n) => $n->kind === 'late' && $n->minutes === 15);
        $this->actingAs($this->seller)->patch('/seller/inspections/'.$inspection->id, ['action' => 'move', 'date' => '2026-12-13', 'start' => '10:00', 'end' => '10:30']);
        Notification::assertSentOnDemand(InspectionUpdate::class, fn (InspectionUpdate $n) => $n->kind === 'moved');
        $this->actingAs($this->seller)->patch('/seller/inspections/'.$inspection->id, ['action' => 'cancel']);
        Notification::assertSentOnDemand(InspectionUpdate::class, fn (InspectionUpdate $n) => $n->kind === 'cancelled');
        $this->assertSame('cancelled', $booking->fresh()?->status);
        $this->assertStringContainsString('has been cancelled', $this->texts);
    }

    public function test_private_inspection_requests_need_a_verified_mobile_and_the_seller_offers_a_time(): void
    {
        $this->post($this->page().'/inspection-code', ['phone' => '0412 345 678'])->assertSessionHas('inspection_code_sent', 'sms');
        preg_match('/code is (\d{6})/', $this->texts, $m);
        $this->assertNotEmpty($m);

        $this->post($this->page().'/inspection-requests', ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412345678', 'code' => '000000', 'preferred_times' => 'Weekday evenings'])->assertSessionHasErrors('code');
        $this->post($this->page().'/inspection-requests', ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'phone' => '0412345678', 'code' => $m[1], 'preferred_times' => 'Weekday evenings'])->assertSessionHasNoErrors();
        $request = InspectionRequest::query()->sole();
        $this->assertNotNull($request->mobile_verified_at);

        $this->actingAs($this->seller)->get('/seller/inspections')->assertInertia(fn (AssertableInertia $p) => $p->component('inspections/index')->where('requests.0.preferred_times', 'Weekday evenings'));
        $this->actingAs($this->seller)->post('/seller/inspection-requests/'.$request->id.'/accept', ['date' => '2026-12-10', 'start' => '17:30', 'end' => '18:00'])->assertSessionHas('status');
        $this->assertSame('booked', $request->fresh()?->status);
        $private = Inspection::query()->where('type', InspectionType::Private->value)->sole();
        $this->assertSame('booked', InspectionBooking::query()->where('inspection_id', $private->id)->sole()->status);
        Notification::assertSentOnDemand(BookingConfirmed::class);
        $this->get($this->page())->assertInertia(fn (AssertableInertia $p) => $p->has('listing.inspections', 0)); // private times are not advertised
    }

    public function test_qr_and_kiosk_check_in_and_the_attendee_register(): void
    {
        $inspection = $this->openHome('2026-12-09', '10:00', '10:30');
        $this->book($inspection);
        $token = (string) $this->listing->fresh()?->checkin_token;

        $this->get('/check-in/'.$token)->assertInertia(fn (AssertableInertia $p) => $p->component('inspection/check-in')->where('inspection', 'Wed 9 Dec, 10:00–10:30am'));
        $this->post('/check-in/'.$token, ['name' => 'Bea Buyer', 'phone' => '0412 345 678', 'share_with_seller' => false])->assertSessionHas('status');
        $this->post('/check-in/'.$token, ['name' => 'Cal Buyer'])->assertSessionHasErrors('email');
        $this->assertSame('attended', InspectionBooking::query()->sole()->status);
        $this->assertSame('qr', InspectionAttendance::query()->sole()->method);

        // The kiosk: locked with a PIN.
        $this->actingAs($this->seller)->get('/seller/inspections/'.$inspection->id.'/kiosk')->assertForbidden();
        $this->actingAs($this->seller)->post('/seller/inspections/'.$inspection->id.'/kiosk', ['pin' => '4321'])->assertRedirect('/seller/inspections/'.$inspection->id.'/kiosk');
        $this->actingAs($this->seller)->get('/seller/inspections/'.$inspection->id.'/kiosk')->assertInertia(fn (AssertableInertia $p) => $p->where('kiosk', true));
        $this->actingAs($this->seller)->post('/seller/inspections/'.$inspection->id.'/check-in', ['name' => 'Cal Buyer', 'email' => 'cal@buyer.test', 'share_with_seller' => true, 'marketing' => true]);
        $this->assertSame('kiosk', InspectionAttendance::query()->latest('id')->firstOrFail()->method);
        $this->assertTrue(Contact::query()->where('email', 'cal@buyer.test')->sole()->canMarket());
        $this->actingAs($this->seller)->post('/seller/inspections/'.$inspection->id.'/kiosk/exit', ['pin' => '1111'])->assertSessionHasErrors('pin');
        $this->actingAs($this->seller)->post('/seller/inspections/'.$inspection->id.'/kiosk/exit', ['pin' => '4321'])->assertRedirect('/seller/inspections/'.$inspection->id);

        $this->actingAs($this->seller)->get('/seller/inspections/'.$inspection->id)->assertInertia(fn (AssertableInertia $p) => $p
            ->has('attendees', 2)
            ->where('attendees.0.name', 'Buyer 1')->where('attendees.0.contact', 'Kept private; reply through SoldSolo')
            ->where('attendees.1.name', 'Cal Buyer')
            ->where('shareUrl', url('/inspection-share/'.$inspection->safety_token)));
        $this->get('/inspection-share/'.$inspection->safety_token)->assertInertia(fn (AssertableInertia $p) => $p->where('checkedIn', 2)->where('booked', 0));

        $this->travelTo(Carbon::parse('2026-12-09 14:00', 'Australia/Sydney'));
        $this->get('/check-in/'.$token)->assertInertia(fn (AssertableInertia $p) => $p->where('inspection', null));
        $this->post('/check-in/'.$token, ['name' => 'Late', 'email' => 'late@x.test'])->assertStatus(422);
    }

    public function test_same_day_follow_up_feedback_and_the_vendor_report(): void
    {
        $inspection = $this->openHome('2026-12-09', '10:00', '10:30');
        $this->book($inspection, 'noshow@buyer.test');
        $attendance = app(Inspections::class)->checkIn($inspection, ['name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'share_with_seller' => true], 'qr');
        $attendance->forceFill(['interest' => 'hot'])->save();

        $this->travelTo(Carbon::parse('2026-12-09 11:05', 'Australia/Sydney'));
        $this->artisan('soldly:inspections:run');
        $this->assertSame('no_show', InspectionBooking::query()->sole()->status);
        Notification::assertSentOnDemand(AttendeeThanks::class, fn (AttendeeThanks $n, array $c, AnonymousNotifiable $to) => isset($to->routes['mail']['bea@buyer.test']));
        Notification::assertSentTo($this->seller, HostSummary::class, fn (HostSummary $n) => $n->attended === 1 && $n->noShows === 1 && $n->hot === ['Bea Buyer']);
        $this->artisan('soldly:inspections:run');
        Notification::assertSentToTimes($this->seller, HostSummary::class, 1);

        $this->get('/inspection-feedback/'.$attendance->feedback_token)->assertInertia(fn (AssertableInertia $p) => $p->component('inspection/feedback')->where('done', false));
        $this->post('/inspection-feedback/'.$attendance->feedback_token, ['opinion' => 'love', 'price' => 'about_right', 'comments' => 'Great light', 'wants_contract' => true])->assertSessionHas('status');
        $this->post('/inspection-feedback/'.$attendance->feedback_token, ['opinion' => 'love'])->assertStatus(422);
        $conversation = Conversation::query()->whereHas('contact', fn ($q) => $q->where('email', 'bea@buyer.test'))->sole();
        $this->assertStringContainsString("Feedback after the inspection: Loved it.\nPrice: About right.\nWould like the contract.\nGreat light", (string) $conversation->messages()->latest('id')->value('body'));

        $this->actingAs($this->seller)->get('/seller/listings/'.$this->listing->public_id.'/inspection-report')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('inspections/report')->where('report.totals.attendees', 1)->where('report.opinions.Loved it', 1)->where('report.comments.0', 'Great light')->where('canShare', false));
    }

    public function test_agencies_share_the_vendor_report_by_a_signed_link(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'seller_id' => null, 'lead_agent_id' => $agent->id, 'status' => ListingStatus::Active, 'listed_at' => now()]);

        $this->actingAs($principal)->post('/agency/listings/'.$listing->public_id.'/inspection-report/share', ['email' => 'vendor@home.test'])->assertSessionHas('status');
        $url = '';
        Notification::assertSentOnDemand(VendorReportShared::class, function (VendorReportShared $n) use (&$url) {
            $url = $n->url;

            return true;
        });
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('inspection/report'));
        $this->get('/inspection-reports/'.$listing->public_id)->assertForbidden();

        $this->actingAs($agent)->get('/agent/listings/'.$listing->public_id.'/inspection-report')->assertOk();
        $other = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($other)->get('/agent/listings/'.$listing->public_id.'/inspection-report')->assertNotFound();
    }
}
