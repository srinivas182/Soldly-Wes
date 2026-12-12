<?php

namespace Tests\Feature\Launch;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Notifications\BetaInvitation;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** soldly:beta:team makes the test agency and an account for every role (Sprint 27.1). */
class BetaTeamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
    }

    public function test_it_makes_an_approved_agency_and_every_role_with_set_password_links(): void
    {
        $this->assertSame(0, Artisan::call('soldly:beta:team', ['inbox' => 'qa@mcs.example', '--as' => ['principal:wes@agency.example']]));
        $out = Artisan::output();

        $agency = Agency::query()->where('name', 'Beta Test Realty')->sole();
        $this->assertSame(AgencyStatus::Active, $agency->status);
        $this->assertNotNull($agency->licence_verified_at);
        $this->assertTrue($agency->subscription->trial_ends_at->gt(now()->addDays(80)));

        $principal = User::query()->where('email', 'wes@agency.example')->sole();
        $this->assertSame(AgencyRole::Principal, $principal->roleIn($agency->id));
        $this->assertSame(AgencyRole::Admin, User::query()->where('email', 'qa+beta-admin@mcs.example')->sole()->roleIn($agency->id));
        $this->assertSame(AgencyRole::Assistant, User::query()->where('email', 'qa+beta-assistant@mcs.example')->sole()->roleIn($agency->id));
        $this->assertSame(PlatformRole::Support, User::query()->where('email', 'qa+beta-support@mcs.example')->sole()->platform_role);
        $house = Storefront::query()->where('is_house', true)->sole();
        $this->assertSame($house->id, User::query()->where('email', 'qa+beta-seller@mcs.example')->sole()->storefront_id);
        $this->assertSame($agency->storefront?->id ?? Storefront::query()->where('agency_id', $agency->id)->value('id'),
            User::query()->where('email', 'qa+beta-seller2@mcs.example')->sole()->storefront_id);
        $this->assertSame(10, User::query()->whereNotNull('email_verified_at')->count());
        $this->assertSame(10, substr_count($out, '/reset-password/'));
        Notification::assertNotSentTo(User::query()->get(), BetaInvitation::class);

        // Run again: nothing duplicated, fresh links, and --send emails them instead.
        $this->assertSame(0, Artisan::call('soldly:beta:team', ['inbox' => 'qa@mcs.example', '--as' => ['principal:wes@agency.example'], '--send' => true]));
        $this->assertSame(1, Agency::query()->count());
        $this->assertSame(10, User::query()->count());
        $this->assertStringNotContainsString('/reset-password/', Artisan::output());
        Notification::assertSentTo($principal, BetaInvitation::class);
        Notification::assertSentTimes(BetaInvitation::class, 10);
    }

    public function test_on_the_demo_site_every_account_can_share_one_password(): void
    {
        config(['soldly.demo.enabled' => false]);
        $this->assertSame(1, Artisan::call('soldly:beta:team', ['inbox' => 'qa@mcs.example', '--password' => 'Beta-Test-2026']));
        $this->assertStringContainsString('demo site only', Artisan::output());

        config(['soldly.demo.enabled' => true]);
        $this->assertSame(1, Artisan::call('soldly:beta:team', ['inbox' => 'qa@mcs.example', '--password' => 'short']));

        $this->assertSame(0, Artisan::call('soldly:beta:team', ['inbox' => 'qa@mcs.example', '--password' => 'Beta-Test-2026']));
        $out = Artisan::output();
        $this->assertStringNotContainsString('Beta-Test-2026', $out); // never printed
        $this->assertStringNotContainsString('/reset-password/', $out);
        $this->assertTrue(Hash::check('Beta-Test-2026', User::query()->where('email', 'qa+beta-agent@mcs.example')->sole()->password));
        $this->assertTrue(Hash::check('Beta-Test-2026', User::query()->where('email', 'qa+beta-buyer2@mcs.example')->sole()->password));
    }

    public function test_the_nightly_demo_rebuild_can_be_paused(): void
    {
        $scheduled = fn () => collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'soldly:demo:reset'));
        config(['soldly.demo.enabled' => true, 'soldly.demo.nightly_reset' => false]);
        $this->assertFalse($this->scheduleWith($scheduled));
        config(['soldly.demo.nightly_reset' => true]);
        $this->assertTrue($this->scheduleWith($scheduled));
    }

    private function scheduleWith(callable $check): bool
    {
        $this->app->forgetInstance(Schedule::class);
        $this->app->singleton(Schedule::class, fn () => new Schedule);
        \Illuminate\Support\Facades\Schedule::clearResolvedInstances();
        require base_path('routes/console.php');

        return $check();
    }

    public function test_it_never_turns_a_super_admin_into_a_tester(): void
    {
        User::factory()->superAdmin()->create(['email' => 'qa+beta-buyer@mcs.example']);

        $this->assertSame(1, Artisan::call('soldly:beta:team', ['inbox' => 'qa@mcs.example']));
        $this->assertStringContainsString('already SoldSolo staff', Artisan::output());
        $this->assertSame(0, Agency::query()->count());
    }

    public function test_the_launch_check_asks_for_text_messages(): void
    {
        config(['messaging.twilio.account_sid' => null]);
        Artisan::call('soldly:launch:check');
        $this->assertStringContainsString('Set TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN and TWILIO_SMS_FROM.', Artisan::output());
    }
}
