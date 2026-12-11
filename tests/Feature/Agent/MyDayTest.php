<?php

namespace Tests\Feature\Agent;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Calendar\CalendarFailed;
use App\Domain\Agent\Calendar\CalendarProvider;
use App\Domain\Agent\Calendar\CalendarProviders;
use App\Domain\Agent\Models\CalendarConnection;
use App\Domain\Agent\Models\CalendarEvent;
use App\Domain\Agent\Models\Task;
use App\Domain\Contact\Models\Contact;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Connectors\FakeCrmConnector;
use App\Domain\Crm\CrmSync;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Crm\Models\CrmLink;
use App\Domain\Inspection\Inspections;
use App\Domain\Leads\Models\Appraisal;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sale\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Sprint 14.4: "My day", tasks, calendar sync and earnings. */
class MyDayTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    /** @var array{events: list<array<string, mixed>>, saved: list<array<string, mixed>>, deleted: list<string>, fail: string|null, reconnect: bool} */
    public array $cal = ['events' => [], 'saved' => [], 'deleted' => [], 'fail' => null, 'reconnect' => false];

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-14 08:00', 'Australia/Sydney')); // a Monday morning
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Amy Agent']);
        $test = $this;
        app(CalendarProviders::class)->fake('google', new class($test) implements CalendarProvider
        {
            public function __construct(private readonly MyDayTest $t) {}

            public function key(): string
            {
                return 'google';
            }

            public function label(): string
            {
                return 'Google Calendar';
            }

            public function configured(): bool
            {
                return true;
            }

            public function authUrl(string $state, string $redirect): string
            {
                return 'https://accounts.google.test/auth?state='.$state.'&redirect_uri='.urlencode($redirect);
            }

            public function exchange(string $code, string $redirect): array
            {
                return ['access' => 'acc', 'refresh' => 'ref', 'expires_at' => now()->addHour()->getTimestamp(), 'email' => 'amy@gmail.test'];
            }

            public function refresh(CalendarConnection $connection): array
            {
                if ($this->t->cal['reconnect']) {
                    throw new CalendarFailed('Google stopped SoldSolo’s access to your calendar. Connect it again.', reconnect: true);
                }

                return ['access' => 'acc2', 'refresh' => 'ref', 'expires_at' => now()->addHour()->getTimestamp()];
            }

            public function changes(CalendarConnection $connection): array
            {
                if ($this->t->cal['fail'] !== null) {
                    throw new CalendarFailed($this->t->cal['fail']);
                }
                $events = $this->t->cal['events'];
                $this->t->cal['events'] = [];

                return ['events' => $events, 'sync_token' => 'tok-'.count($events)];
            }

            public function save(CalendarConnection $connection, ?string $eventId, string $title, Carbon $startsAt, Carbon $endsAt, string $location, string $details): string
            {
                $this->t->cal['saved'][] = ['id' => $eventId, 'title' => $title, 'starts_at' => $startsAt->toIso8601String()];

                return $eventId ?? 'evt-'.count($this->t->cal['saved']);
            }

            public function delete(CalendarConnection $connection, string $eventId): void
            {
                $this->t->cal['deleted'][] = $eventId;
            }
        });
    }

    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDays(12),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', ...$attributes]);
    }

    private function deal(array $attributes = []): PipelineDeal
    {
        return PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->agent->id, 'name' => 'Ivy Moss', 'phone' => '+61412000999', 'address' => '9 Bay St, Manly',
            'stage' => 'appraisal_booked', 'source' => 'website', 'expected_price' => 1000000, 'commission_percent' => 2, ...$attributes]);
    }

    private function connectCalendar(): CalendarConnection
    {
        $this->actingAs($this->agent)->from('/agent')->get('/calendar/google/connect')->assertRedirectContains('accounts.google.test');
        $state = (string) session('calendar_state')['state'];
        $this->get('/calendar/google/callback?code=abc&state='.$state)->assertRedirect('/agent');

        return CalendarConnection::query()->sole();
    }

    public function test_tasks_repeat_link_to_records_and_stay_with_their_owner(): void
    {
        $contact = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'kind' => 'vendor', 'source' => 'enquiry']);
        $this->actingAs($this->agent)->post('/agent/tasks', ['title' => 'Call the vendor', 'due_at' => '2026-12-14 10:00', 'repeat' => 'weekly', 'about_type' => 'contact', 'about_id' => $contact->id])->assertSessionHasNoErrors();
        $task = Task::query()->sole();
        $this->assertSame([$this->agent->id, 'contact', $contact->id, '2026-12-13T23:00:00+00:00'], [$task->user_id, $task->about_type, $task->about_id, $task->due_at?->toIso8601String()]);

        $this->patch("/agent/tasks/{$task->id}", ['action' => 'done'])->assertSessionHas('status', 'Done. It’s back on Mon 21 Dec.');
        $this->assertNotNull($task->fresh()?->done_at);
        $this->assertSame('2026-12-20T23:00:00+00:00', Task::query()->whereNull('done_at')->sole()->due_at?->toIso8601String());

        $other = Agency::factory()->create();
        $theirs = Contact::query()->create(['agency_id' => $other->id, 'name' => 'Not ours', 'source' => 'enquiry', 'kind' => 'buyer']);
        $this->post('/agent/tasks', ['title' => 'x', 'about_type' => 'contact', 'about_id' => $theirs->id])->assertSessionHasErrors('about_id');

        $pats = Task::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->principal->id, 'title' => 'Pat’s own', 'repeat' => 'none', 'source' => 'agent']);
        $this->patch("/agent/tasks/{$pats->id}", ['action' => 'done'])->assertNotFound();
        $this->actingAs($this->principal)->patch("/agency/tasks/{$pats->id}", ['action' => 'done'])->assertSessionHasNoErrors();

        $this->actingAs($this->principal)->get("/agency/contacts/{$contact->id}")->assertInertia(fn ($page) => $page->where('tasks.0.title', 'Call the vendor')->where('tasks.0.who', 'Amy Agent'));
    }

    public function test_my_day_brings_the_agents_whole_day_together(): void
    {
        $listing = $this->listing(['auction_at' => Carbon::parse('2026-12-14 15:00', 'Australia/Sydney')->utc()]);
        $open = Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => Carbon::parse('2026-12-14 10:00', 'Australia/Sydney')->utc(),
            'ends_at' => Carbon::parse('2026-12-14 10:30', 'Australia/Sydney')->utc(), 'host_user_id' => $this->agent->id]);
        $buyer = Contact::query()->create(['agency_id' => $this->agency->id, 'name' => 'Cal Ng', 'mobile' => '+61412000111', 'source' => 'enquiry', 'kind' => 'buyer']);
        $open->bookings()->create(['contact_id' => $buyer->id, 'status' => 'booked', 'source' => 'web', 'people' => 1, 'token' => str_repeat('a', 32)]);
        $deal = $this->deal();
        Appraisal::query()->create(['pipeline_deal_id' => $deal->id, 'agent_id' => $this->agent->id, 'starts_at' => Carbon::parse('2026-12-14 13:00', 'Australia/Sydney')->utc(), 'minutes' => 45, 'location' => '9 Bay St, Manly']);
        $sold = $this->listing(['street_number' => '3', 'status' => ListingStatus::Sold]);
        Sale::query()->withoutGlobalScopes()->create(['listing_id' => $sold->id, 'agency_id' => $this->agency->id, 'state' => 'NSW', 'price_cents' => 150000000, 'status' => 'unconditional', 'settlement_due_on' => '2026-12-14']);
        Task::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->agent->id, 'title' => 'Overdue thing', 'due_at' => now()->subDay(), 'repeat' => 'none', 'source' => 'agent']);
        Task::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->agent->id, 'title' => 'Today thing', 'due_at' => now()->addHours(2), 'repeat' => 'none', 'source' => 'agent', 'about_type' => 'deal', 'about_id' => $deal->id]);
        $this->deal(['name' => 'Under offer deal', 'stage' => 'under_offer', 'expected_price' => 2000000]);
        $this->deal(['name' => 'Settled deal', 'stage' => 'settled', 'expected_price' => 500000, 'stage_changed_at' => now()->subMonth()]);
        $c = CalendarConnection::query()->create(['user_id' => $this->agent->id, 'provider' => 'google', 'tokens' => ['access' => 'a', 'refresh' => 'r', 'expires_at' => now()->addHour()->getTimestamp()]]);
        CalendarEvent::query()->create(['calendar_connection_id' => $c->id, 'user_id' => $this->agent->id, 'provider_event_id' => 'x', 'starts_at' => Carbon::parse('2026-12-14 12:00', 'Australia/Sydney')->utc(),
            'ends_at' => Carbon::parse('2026-12-14 12:30', 'Australia/Sydney')->utc(), 'busy' => true, 'title' => null]);
        $this->actingAs($this->principal)->put("/agency/earnings/{$this->agent->id}/split", ['percent' => 40])->assertSessionHasNoErrors();

        $this->actingAs($this->agent)->get('/agent')->assertOk()->assertInertia(fn ($page) => $page->component('areas/agent/home')
            ->where('myDay.timeline.0.kind', 'Settlement')
            ->where('myDay.timeline.1.kind', 'Open home')
            ->where('myDay.timeline.2.kind', 'Your calendar')->where('myDay.timeline.2.title', 'Busy')
            ->where('myDay.timeline.3.kind', 'Appraisal')->where('myDay.timeline.3.phone', '+61412000999')
            ->where('myDay.timeline.4.kind', 'Auction')
            ->where('myDay.tasks.overdue.0.title', 'Overdue thing')
            ->where('myDay.tasks.today.0.about.href', "/agent/pipeline/{$deal->id}")
            ->where('myDay.next_inspection.booked', 1)
            ->where('myDay.next_inspection.messages.15', fn ($m) => str_contains($m, 'will start about 15 minutes late'))
            ->where('myDay.earnings.under_contract', 4000000)
            ->where('myDay.earnings.settled', 1000000)
            ->where('myDay.earnings.split', 40)
            ->where('myDay.earnings.take_home.under_contract', 1600000)
            ->where('myDay.listings.0.days', 12)
            ->where('myDay.pipeline.stages.0.label', 'Appraisal booked'));
    }

    public function test_principals_see_earnings_by_agent_and_download_them(): void
    {
        $this->deal(['stage' => 'sold', 'expected_price' => 1000000]);
        $this->actingAs($this->agent)->get('/agency/earnings')->assertForbidden();
        $this->actingAs($this->principal)->put("/agency/earnings/{$this->agent->id}/split", ['percent' => 55.5])->assertSessionHas('status', 'Amy Agent’s split is now 55.5% from today.');
        $this->put("/agency/earnings/{$this->agent->id}/split", ['percent' => 101])->assertSessionHasErrors('percent');
        $this->get('/agency/earnings')->assertInertia(fn ($page) => $page->where('agents.0.name', 'Amy Agent')->where('agents.0.unconditional', 2000000)->where('agents.0.take_home.unconditional', 1110000));
        $csv = $this->get('/agency/earnings/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Amy Agent",55.5,', $csv);
    }

    public function test_calendars_connect_and_sync_both_ways_without_reading_private_events(): void
    {
        $listing = $this->listing();
        $inspection = Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'host_user_id' => $this->agent->id]);
        $deal = $this->deal();
        $appraisal = Appraisal::query()->create(['pipeline_deal_id' => $deal->id, 'agent_id' => $this->agent->id, 'starts_at' => now()->addDays(2), 'minutes' => 45, 'location' => '9 Bay St']);
        $this->cal['events'] = [
            ['id' => 'p1', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour(), 'busy' => true, 'private' => true, 'title' => 'Doctor', 'cancelled' => false],
            ['id' => 'p2', 'starts_at' => now()->addDays(3)->addHours(3), 'ends_at' => now()->addDays(3)->addHours(4), 'busy' => true, 'private' => false, 'title' => 'Team lunch', 'cancelled' => false],
        ];

        $c = $this->connectCalendar();
        $this->assertSame(['active', 'amy@gmail.test', 'tok-2'], [$c->status, $c->account_email, $c->sync_token]);
        $this->assertSame([null, 'Team lunch'], [CalendarEvent::query()->where('provider_event_id', 'p1')->value('title'), CalendarEvent::query()->where('provider_event_id', 'p2')->value('title')]);
        $this->assertSame(['Open home: 12 Harbour St, Manly NSW 2095', 'Appraisal: Ivy Moss'], array_column($this->cal['saved'], 'title'));

        // Busy times stop clashing bookings.
        try {
            app(Pipeline::class)->bookAppraisal($deal, $this->agent, now()->addDays(3)->addMinutes(15), '9 Bay St');
            $this->fail('Expected a clash');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Your calendar shows you’re busy then', $e->errors()['starts_at'][0]);
        }
        try {
            app(Inspections::class)->schedule($listing, ['starts_at' => now()->addDays(3)->addHours(3), 'ends_at' => now()->addDays(3)->addHours(3)->addMinutes(30)], $this->agent);
            $this->fail('Expected a clash');
        } catch (ValidationException) {
        }

        // Moved in the calendar: an appraisal follows; an open home becomes a task.
        $appraisalRow = CalendarEvent::query()->where('source_type', 'appraisal')->sole();
        $inspectionRow = CalendarEvent::query()->where('source_type', 'inspection')->sole();
        $this->cal['saved'] = [];
        $this->cal['events'] = [
            ['id' => $appraisalRow->provider_event_id, 'starts_at' => now()->addDays(2)->addHour(), 'ends_at' => now()->addDays(2)->addHours(2), 'busy' => true, 'private' => false, 'title' => 'x', 'cancelled' => false],
            ['id' => $inspectionRow->provider_event_id, 'starts_at' => now()->addDay()->addHour(), 'ends_at' => now()->addDay()->addHours(2), 'busy' => true, 'private' => false, 'title' => 'x', 'cancelled' => false],
        ];
        $this->artisan('soldly:calendar:sync')->assertSuccessful();
        $this->assertSame(now()->addDays(2)->addHour()->toIso8601String(), $appraisal->fresh()?->starts_at->toIso8601String());
        $this->assertSame(60, $appraisal->fresh()?->minutes);
        $this->assertSame($inspection->starts_at->toIso8601String(), $inspection->fresh()?->starts_at->toIso8601String());
        $this->assertStringContainsString('was moved in your calendar', (string) Task::query()->where('source', 'calendar')->value('title'));

        // Cancelled in SoldSolo: taken out of the calendar. Deleted by the agent in the calendar: not put back.
        $inspection->forceFill(['cancelled_at' => now()])->save();
        $this->cal['events'] = [['id' => $appraisalRow->provider_event_id, 'starts_at' => now(), 'ends_at' => now(), 'busy' => true, 'private' => false, 'title' => null, 'cancelled' => true]];
        $this->artisan('soldly:calendar:sync');
        $this->assertSame([$inspectionRow->provider_event_id], $this->cal['deleted']);
        $this->cal['saved'] = [];
        $appraisal->forceFill(['location' => '9 Bay Street'])->save();
        $this->artisan('soldly:calendar:sync');
        $this->assertSame([], $this->cal['saved']);

        // Access withdrawn: the agent is asked to connect again.
        $this->cal['reconnect'] = true;
        $c->forceFill(['tokens' => ['access' => 'a', 'refresh' => 'r', 'expires_at' => now()->subMinute()->getTimestamp()]])->save();
        $this->artisan('soldly:calendar:sync');
        $this->assertSame(['disconnected', 'Google stopped SoldSolo’s access to your calendar. Connect it again.'], [$c->fresh()?->status, $c->fresh()?->last_error]);
        $this->actingAs($this->agent)->delete('/calendar/google')->assertSessionHasNoErrors();
        $this->assertSame(0, CalendarConnection::query()->count());
    }

    public function test_the_calendar_callback_checks_its_state(): void
    {
        $this->actingAs($this->agent)->get('/calendar/google/connect');
        $this->get('/calendar/google/callback?code=abc&state=forged')->assertSessionHas('status', 'That didn’t work. Try connecting your calendar again.');
        $this->assertSame(0, CalendarConnection::query()->count());
    }

    public function test_tasks_sync_with_the_agencys_crm(): void
    {
        $crm = new FakeCrmConnector;
        $crm->users = [['id' => 'u1', 'name' => 'Amy Agent', 'email' => strtolower($this->agent->email)]];
        app(CrmConnectors::class)->fake('vaultre', $crm);
        $this->actingAs($this->principal)->post('/agency/crm', ['crm' => 'vaultre', 'credentials' => ['token' => 't']]);
        $c = CrmConnection::query()->sole();
        $this->post("/agency/crm/{$c->id}/start");

        $this->actingAs($this->agent)->post('/agent/tasks', ['title' => 'Send the contract', 'due_at' => '2026-12-15 09:00']);
        $saved = collect($crm->saves)->where('type', 'task')->sole();
        $this->assertSame(['Send the contract', 'u1', false], [$saved['values']['title'], $saved['values']['owner'], $saved['values']['done']]);

        $remote = (string) CrmLink::query()->where('local_type', 'task')->value('remote_id');
        $crm->put('task', $remote, array_merge($crm->records['task'][$remote]['values'], ['done' => true]), now()->addMinute());
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertNotNull(Task::query()->sole()->done_at);

        $crm->put('task', 'new-1', ['title' => 'From the CRM', 'owner' => 'u1', 'done' => false, 'due_at' => '2026-12-16T00:00:00+00:00'], now()->addMinutes(2));
        app(CrmSync::class)->pull($c->fresh() ?? $c);
        $this->assertSame([$this->agent->id, 'crm'], [Task::query()->where('title', 'From the CRM')->value('user_id'), Task::query()->where('title', 'From the CRM')->value('source')]);
    }
}
