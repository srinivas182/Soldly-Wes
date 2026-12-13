<?php

namespace Tests\Feature\Booking;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Calendar\CalendarSync;
use App\Domain\Agent\MyDay;
use App\Domain\Booking\Booking;
use App\Domain\Booking\Bookings;
use App\Domain\Booking\BookingSlots;
use App\Domain\Booking\Notifications\BookingNotice;
use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 33.3: book a call, video call or appraisal straight into an agent's free times. */
class BookingsTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'http://geelong.stores.soldly.test';

    private Agency $agency;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        // Monday 15 March 2027, 8am in Melbourne.
        Carbon::setTestNow(Carbon::parse('2027-03-15 08:00', 'Australia/Melbourne'));
        $this->agency = Agency::factory()->create(['name' => 'Real Estate Geelong', 'licence_state' => 'VIC']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Real Estate Geelong', 'slug' => 'geelong']);
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent', 'published' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<string> start times on a day, as "H:i" in Melbourne */
    private function times(string $kind, string $date): array
    {
        $setting = app(BookingSlots::class)->settings($this->agency->id, $this->sam->id);
        $day = collect(app(BookingSlots::class)->for($setting, $kind))->firstWhere('date', $date);

        return array_map(fn ($s) => Carbon::parse($s['start'])->setTimezone('Australia/Melbourne')->format('H:i'), $day['slots'] ?? []);
    }

    private function at(string $local): string
    {
        return Carbon::parse($local, 'Australia/Melbourne')->utc()->toIso8601String();
    }

    public function test_free_times_keep_clear_of_notice_hours_open_homes_and_the_agents_calendar(): void
    {
        $setting = app(BookingSlots::class)->settings($this->agency->id, $this->sam->id);
        $this->assertSame('Australia/Melbourne', $setting->timezone); // from the agency's state
        $monday = $this->times('call', '2027-03-15');
        $this->assertSame('10:00', $monday[0]); // 2 hours' notice from 8am
        $this->assertSame('16:45', end($monday)); // a 15-minute call ends by 5pm
        $this->assertSame([], $this->times('call', '2027-03-21')); // Sunday off
        $saturday = $this->times('call', '2027-03-20');
        $this->assertSame('11:45', end($saturday));

        // A busy block in the agent's own calendar, and an open home.
        $connection = DB::table('calendar_connections')->insertGetId(['user_id' => $this->sam->id, 'provider' => 'google', 'tokens' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('calendar_events')->insert(['calendar_connection_id' => $connection, 'user_id' => $this->sam->id, 'provider_event_id' => 'e1', 'starts_at' => Carbon::parse('2027-03-16 10:00', 'Australia/Melbourne')->utc(), 'ends_at' => Carbon::parse('2027-03-16 11:00', 'Australia/Melbourne')->utc(), 'busy' => true, 'created_at' => now(), 'updated_at' => now()]);
        $tuesday = $this->times('call', '2027-03-16');
        $this->assertNotContains('10:00', $tuesday);
        $this->assertNotContains('10:45', $tuesday); // ends inside the busy block plus the 15-minute gap
        $this->assertNotContains('09:45', $tuesday); // its gap runs into the busy block
        $this->assertContains('11:15', $tuesday);
        // Appraisals keep 30 minutes' travel either side.
        $this->assertNotContains('11:15', $this->times('appraisal', '2027-03-16'));
        $this->assertContains('11:30', $this->times('appraisal', '2027-03-16'));
    }

    public function test_a_visitor_books_an_appraisal_and_it_becomes_a_contact_a_thread_and_a_deal(): void
    {
        $this->get(self::SITE.'/agents/sam-agent/book?kind=appraisal')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/agent-booking')->where('kind', 'appraisal')->has('kinds', 3)->where('days.0.date', '2027-03-15'));

        $this->post(self::SITE.'/agents/sam-agent/book', ['kind' => 'appraisal', 'starts_at' => $this->at('2027-03-17 14:00'), 'name' => 'Val Vendor', 'email' => 'val@vendor.test', 'mobile' => '0412 345 678'])
            ->assertSessionHasErrors('address');
        $this->post(self::SITE.'/agents/sam-agent/book', ['kind' => 'appraisal', 'starts_at' => $this->at('2027-03-17 14:00'), 'name' => 'Val Vendor', 'email' => 'val@vendor.test', 'mobile' => '0412 345 678', 'address' => '8 Sea Pde, Geelong'])
            ->assertRedirect();
        $booking = Booking::query()->sole();
        $this->assertSame($this->sam->id, $booking->user_id);
        $contact = Contact::query()->where('email', 'val@vendor.test')->sole();
        $this->assertSame('vendor', $contact->kind);
        $this->assertSame($this->sam->id, $contact->agent_id);
        $this->assertNotNull($booking->conversation_id);
        $deal = PipelineDeal::query()->withoutGlobalScopes()->findOrFail($booking->pipeline_deal_id);
        $this->assertSame('appraisal_booked', $deal->stage);
        $this->assertSame('8 Sea Pde, Geelong', $deal->address);
        Notification::assertSentOnDemand(BookingNotice::class, fn ($n, $channels, AnonymousNotifiable $notifiable) => array_key_exists('val@vendor.test', (array) ($notifiable->routes['mail'] ?? [])));
        Notification::assertSentTo($this->sam, BookingNotice::class);

        // The time is gone, for this and for a clashing call.
        $this->assertNotContains('14:00', $this->times('appraisal', '2027-03-17'));
        $this->assertNotContains('14:30', $this->times('call', '2027-03-17'));
        $this->post(self::SITE.'/agents/sam-agent/book', ['kind' => 'call', 'starts_at' => $this->at('2027-03-17 14:15'), 'name' => 'Late', 'email' => 'late@x.test'])->assertSessionHasErrors('starts_at');

        // In the agent's calendar sync and on their day.
        $this->assertArrayHasKey("appraisal:{$booking->appraisal_id}", app(CalendarSync::class)->appointments($this->sam->id));
    }

    public function test_the_visitor_moves_and_cancels_from_their_link(): void
    {
        $booking = app(Bookings::class)->book($this->sam, $this->agency->id, 'call', Carbon::parse('2027-03-16 11:00', 'Australia/Melbourne'), ['name' => 'Bea', 'email' => 'bea@buyer.test']);
        $this->get('/bookings/'.$booking->token)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('booking/manage')
            ->where('booking.open', true)->where('booking.agent', 'Sam Agent')->where('booking.when', 'Tuesday 16 March, 11:00am'));
        $this->get('/bookings/'.$booking->token.'.ics')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertArrayHasKey("booking:{$booking->id}", app(CalendarSync::class)->appointments($this->sam->id));

        $this->post('/bookings/'.$booking->token.'/move', ['starts_at' => $this->at('2027-03-16 03:00')])->assertSessionHasErrors('starts_at');
        $this->post('/bookings/'.$booking->token.'/move', ['starts_at' => $this->at('2027-03-18 15:00')])->assertSessionHas('status');
        $this->assertSame('2027-03-18 15:00', $booking->fresh()?->starts_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'));
        $this->post('/bookings/'.$booking->token.'/cancel')->assertSessionHas('status');
        $this->assertSame('cancelled', $booking->fresh()?->status);
        $this->assertSame('visitor', $booking->fresh()?->cancelled_by);
        $this->post('/bookings/'.$booking->token.'/cancel')->assertSessionHasErrors('booking');
    }

    public function test_the_agent_sets_times_cancels_and_marks_bookings(): void
    {
        $this->actingAs($this->sam)->put('http://localhost/agent/bookings/settings', ['enabled' => true, 'kinds' => ['call'], 'hours' => ['1' => [['13:00', '15:00']]],
            'buffer_minutes' => 0, 'travel_minutes' => 0, 'notice_hours' => 0, 'days_ahead' => 7, 'video_link' => 'ftp://x'])->assertSessionHasErrors('video_link');
        $this->actingAs($this->sam)->put('http://localhost/agent/bookings/settings', ['enabled' => true, 'kinds' => ['call'], 'hours' => ['1' => [['13:00', '15:00']]],
            'buffer_minutes' => 0, 'travel_minutes' => 0, 'notice_hours' => 0, 'days_ahead' => 7, 'video_link' => null])->assertSessionHas('status');
        $this->assertSame('13:00', $this->times('call', '2027-03-15')[0]);
        $this->assertSame([], $this->times('call', '2027-03-16'));
        $this->assertSame([], $this->times('video', '2027-03-15'));

        $booking = app(Bookings::class)->book($this->sam, $this->agency->id, 'call', Carbon::parse('2027-03-15 14:00', 'Australia/Melbourne'), ['name' => 'Bea', 'email' => 'bea@buyer.test']);
        $this->actingAs($this->sam)->get('http://localhost/agent/bookings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('upcoming.0.name', 'Bea')->where('link', self::SITE.'/agents/sam-agent/book'));
        $timeline = app(MyDay::class)->for($this->sam, $this->agency->id)['timeline'];
        $this->assertSame('Phone call', collect($timeline)->firstWhere('title', 'Bea')['kind']);

        $this->actingAs($this->sam)->post("http://localhost/agent/bookings/{$booking->id}/mark", ['status' => 'completed'])->assertSessionHasErrors('status'); // not started yet
        Carbon::setTestNow(Carbon::parse('2027-03-15 14:20', 'Australia/Melbourne'));
        $this->actingAs($this->sam)->post("http://localhost/agent/bookings/{$booking->id}/mark", ['status' => 'no_show']);
        $this->assertSame('no_show', $booking->fresh()?->status);

        $other = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($other)->post("http://localhost/agent/bookings/{$booking->id}/cancel")->assertNotFound();
    }

    public function test_an_agent_cancelling_tells_the_visitor_and_reminders_go_once(): void
    {
        $booking = app(Bookings::class)->book($this->sam, $this->agency->id, 'video', Carbon::parse('2027-03-16 10:00', 'Australia/Melbourne'), ['name' => 'Bea', 'email' => 'bea@buyer.test']);
        Carbon::setTestNow(Carbon::parse('2027-03-15 12:00', 'Australia/Melbourne'));
        $this->assertSame(1, app(Bookings::class)->remind());
        $this->assertSame(0, app(Bookings::class)->remind());
        $this->assertNotNull($booking->fresh()?->reminded_day_at);

        $this->actingAs($this->sam)->post("http://localhost/agent/bookings/{$booking->id}/cancel", ['reason' => 'Sick today, sorry.'])->assertSessionHas('status');
        $this->assertSame('agent', $booking->fresh()?->cancelled_by);
        Notification::assertSentTimes(BookingNotice::class, 4); // booked (visitor, agent), reminder, cancelled
    }

    public function test_bookings_go_to_the_colleague_covering_while_the_agent_is_away(): void
    {
        $jo = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Jo Cover']);
        AgentSetting::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'working' => false, 'away_until' => '2027-03-30', 'cover_user_id' => $jo->id]);
        $this->get(self::SITE.'/agents/sam-agent/book')->assertInertia(fn (AssertableInertia $page) => $page->where('agent.name', 'Jo Cover')->where('away.name', 'Sam Agent'));
        $this->post(self::SITE.'/agents/sam-agent/book', ['kind' => 'call', 'starts_at' => $this->at('2027-03-16 11:00'), 'name' => 'Bea', 'email' => 'bea@buyer.test'])->assertRedirect();
        $this->assertSame($jo->id, Booking::query()->sole()->user_id);
    }

    public function test_booking_can_be_switched_off(): void
    {
        app(BookingSlots::class)->settings($this->agency->id, $this->sam->id)->forceFill(['enabled' => false])->save();
        $this->get(self::SITE.'/agents/sam-agent/book')->assertInertia(fn (AssertableInertia $page) => $page->where('kinds', [])->where('days', []));
        $this->post(self::SITE.'/agents/sam-agent/book', ['kind' => 'call', 'starts_at' => $this->at('2027-03-16 11:00'), 'name' => 'Bea', 'email' => 'bea@buyer.test'])->assertSessionHasErrors('kind');
        $this->get(self::SITE.'/agents/sam-agent')->assertInertia(fn (AssertableInertia $page) => $page->where('booking_url', null));
    }
}
