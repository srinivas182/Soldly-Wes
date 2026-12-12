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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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
