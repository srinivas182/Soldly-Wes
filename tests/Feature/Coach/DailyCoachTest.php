<?php

namespace Tests\Feature\Coach;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Buyer\Models\PushSubscription;
use App\Domain\Buyer\Push\WebPush;
use App\Domain\Coach\CoachTips;
use App\Domain\Coach\Models\CoachMessage;
use App\Domain\Coach\Models\CoachPref;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.6: the daily coach (tip of the day, phone tips, evening cheers, switches). */
class DailyCoachTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $agent;

    /** @var list<array{user: int, title: string, body: string, url: string}> */
    public static array $pushed = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        self::$pushed = [];
        $this->agency = Agency::factory()->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->app->instance(AiClient::class, new NoAiClient);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_without_ai_the_tip_comes_from_the_library_and_is_kept_for_the_day(): void
    {
        $first = $this->actingAs($this->agent)->getJson('/agent/coach/today')->assertOk()->json('tip');
        $this->assertContains($first['text'], CoachTips::TIPS);
        $this->assertSame($first, $this->getJson('/agent/coach/today')->json('tip'));
        $this->assertSame('library', CoachMessage::query()->sole()->source);

        $this->postJson('/agent/coach/seen', ['id' => $first['id']])->assertOk();
        $this->assertNull($this->getJson('/agent/coach/today')->json('tip'));
    }

    public function test_the_ai_tip_is_built_from_the_agents_own_day(): void
    {
        $listing = Listing::factory()->active()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id]);
        Enquiry::factory()->count(2)->create(['listing_id' => $listing->id, 'agency_id' => $this->agency->id, 'assigned_to' => $this->agent->id, 'first_replied_at' => null, 'received_at' => now()->subHour()]);
        $ai = (new FakeAiClient)->push('Reply to your two new enquiries before your first call. Fast replies win inspections.');
        $this->app->instance(AiClient::class, $ai);

        $tip = $this->actingAs($this->agent)->getJson('/agent/coach/today')->json('tip');

        $this->assertSame('Reply to your two new enquiries before your first call. Fast replies win inspections.', $tip['text']);
        $this->assertStringContainsString('2 enquiries not replied to yet', $ai->calls[0]['content'][0]['text']);
        $this->assertStringContainsString("TODAY'S THEME", $ai->calls[0]['content'][0]['text']);
        $this->assertSame('ai', CoachMessage::query()->sole()->source);
    }

    public function test_an_ai_tip_that_breaks_the_rules_falls_back_to_the_library(): void
    {
        $this->app->instance(AiClient::class, (new FakeAiClient)->push('Call me on 0412 345 678 for more tips.'));
        $tip = $this->actingAs($this->agent)->getJson('/agent/coach/today')->json('tip');
        $this->assertContains($tip['text'], CoachTips::TIPS);
    }

    public function test_hq_the_agency_and_the_agent_can_each_switch_the_tip_off(): void
    {
        app(Settings::class)->set('coach.enabled', false);
        $this->actingAs($this->agent)->getJson('/agent/coach/today')->assertJson(['tip' => null]);

        app(Settings::class)->set('coach.enabled', true);
        $this->agency->forceFill(['coach_on' => false])->save();
        $this->getJson('/agent/coach/today')->assertJson(['tip' => null]);

        $this->agency->forceFill(['coach_on' => true])->save();
        CoachPref::query()->create(['user_id' => $this->agent->id, 'show' => 'off']);
        $this->getJson('/agent/coach/today')->assertJson(['tip' => null]);
        $this->assertSame(0, CoachMessage::query()->count());
    }

    public function test_choosing_the_card_from_the_modal_is_remembered(): void
    {
        $tip = $this->actingAs($this->agent)->getJson('/agent/coach/today')->json('tip');
        $this->postJson('/agent/coach/seen', ['id' => $tip['id'], 'show' => 'card'])->assertOk();
        $this->assertSame('card', CoachPref::for($this->agent->id)->show);
    }

    public function test_settings_save_and_reject_an_evening_before_the_morning(): void
    {
        $this->actingAs($this->agent)->get('/agent/coach')->assertInertia(fn (AssertableInertia $p) => $p->component('coach/settings')
            ->where('prefs.show', 'modal')->where('prefs.weekends', false)->where('prefs.morning_at', '07:30')->where('canManage', false));

        $valid = ['show' => 'card', 'push_morning' => true, 'push_evening' => false, 'morning_at' => '06:45', 'evening_at' => '18:00', 'weekends' => true, 'timezone' => 'Australia/Perth'];
        $this->put('/agent/coach', $valid)->assertSessionHasNoErrors();
        $pref = CoachPref::for($this->agent->id);
        $this->assertSame(['card', '06:45', 'Australia/Perth', true], [$pref->show, $pref->morning_at, $pref->timezone, $pref->weekends]);

        $this->put('/agent/coach', ['evening_at' => '06:00'] + $valid)->assertSessionHasErrors('evening_at');
        $this->put('/agent/coach', ['timezone' => 'Europe/London'] + $valid)->assertSessionHasErrors('timezone');
    }

    public function test_only_a_principal_can_switch_the_coach_off_for_the_team(): void
    {
        $this->actingAs($this->agent)->put('/agent/coach/team', ['on' => false])->assertForbidden();

        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->actingAs($principal)->put('/agency/coach/team', ['on' => false])->assertSessionHasNoErrors();
        $this->assertFalse($this->agency->fresh()->coach_on);
    }

    public function test_hq_switches_the_coach_for_everyone(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/academy/settings', ['coach' => false])->assertSessionHasNoErrors();
        $this->assertFalse((bool) app(Settings::class)->get('coach.enabled', true));
        $this->assertTrue((bool) app(Settings::class)->get('academy.enabled', true), 'the Academy switch is untouched');
    }

    public function test_no_cheer_without_a_real_win(): void
    {
        $this->subscribe($this->agent);
        $this->artisanCoach('2026-12-16 18:45', 'Australia/Sydney');
        $this->assertSame(0, CoachMessage::query()->where('kind', 'cheer')->count());
    }

    public function test_phones_get_the_morning_tip_once_at_the_chosen_time_and_the_cheer_only_on_a_win(): void
    {
        $this->subscribe($this->agent);

        // 7:00 in Sydney on a Wednesday: too early.
        $this->artisanCoach('2026-12-16 07:00', 'Australia/Sydney');
        $this->assertSame([], self::$pushed);

        $this->artisanCoach('2026-12-16 07:35', 'Australia/Sydney');
        $this->artisanCoach('2026-12-16 07:50', 'Australia/Sydney');
        $this->assertCount(1, self::$pushed, 'one tip a day');
        $this->assertSame('Your tip for today', self::$pushed[0]['title']);
        $this->assertSame('/agent', self::$pushed[0]['url']);

        // A home sells that afternoon; the evening cheer follows.
        Carbon::setTestNow(Carbon::parse('2026-12-16 15:00', 'Australia/Sydney'));
        Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->agent->id, 'sold_at' => now()]);
        $this->artisanCoach('2026-12-16 18:40', 'Australia/Sydney');
        $this->assertCount(2, self::$pushed);
        $this->assertSame('Nice work today', self::$pushed[1]['title']);
        $this->assertStringContainsString('a home sold', self::$pushed[1]['body']);
    }

    public function test_weekends_are_off_by_default_and_the_agents_own_time_zone_is_used(): void
    {
        $this->subscribe($this->agent);
        $this->artisanCoach('2026-12-19 08:00', 'Australia/Sydney'); // Saturday
        $this->assertSame([], self::$pushed);

        CoachPref::query()->create(['user_id' => $this->agent->id, 'timezone' => 'Australia/Perth']);
        $this->artisanCoach('2026-12-17 08:00', 'Australia/Sydney'); // 5:00 in Perth
        $this->assertSame([], self::$pushed);
        $this->artisanCoach('2026-12-17 07:40', 'Australia/Perth');
        $this->assertCount(1, self::$pushed);
    }

    private function subscribe(User $user): void
    {
        PushSubscription::query()->create(['user_id' => $user->id, 'endpoint' => 'https://push.example/'.$user->id, 'endpoint_hash' => hash('sha256', 'e'.$user->id), 'p256dh' => 'k', 'auth' => 'a']);
        $this->app->instance(WebPush::class, new class extends WebPush
        {
            public function configured(): bool
            {
                return true;
            }

            public function send(PushSubscription $subscription, array $message): bool
            {
                DailyCoachTest::$pushed[] = ['user' => $subscription->user_id] + $message;

                return true;
            }
        });
    }

    private function artisanCoach(string $at, string $tz): void
    {
        Carbon::setTestNow(Carbon::parse($at, $tz));
        $this->artisan('soldly:coach:send')->assertSuccessful();
    }
}
