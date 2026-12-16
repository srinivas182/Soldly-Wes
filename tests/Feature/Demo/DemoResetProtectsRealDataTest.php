<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\ResetDemo;
use App\Domain\Identity\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 48.6: demo mode left on must never wipe a live agency's data. */
class DemoResetProtectsRealDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_rebuild_refuses_once_real_people_have_accounts_and_nothing_is_deleted(): void
    {
        config(['soldly.demo.enabled' => true]);
        User::factory()->create(['email' => 'ben@northbank.soldly.test']);
        User::factory()->create(['email' => 'hq@soldsolo.com.au', 'platform_role' => PlatformRole::SuperAdmin]);
        $this->assertSame(0, ResetDemo::realAccounts()); // demo people and staff only

        $agent = User::factory()->create(['email' => 'agent@realestategeelong.com.au']);
        $this->assertSame(1, ResetDemo::realAccounts());

        $this->artisan('soldly:demo:reset --force')
            ->expectsOutputToContain('Not rebuilt: 1 real account(s)')
            ->assertFailed();
        $this->assertModelExists($agent);
        $this->assertSame(3, User::query()->count());
    }
}
