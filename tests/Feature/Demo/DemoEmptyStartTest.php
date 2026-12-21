<?php

namespace Tests\Feature\Demo;

use App\Domain\Identity\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sprint 52.5 (owner, 21 Dec 2026: "delete Northbank, keep only HQ"): an empty start with head office only, and
 * SOLDLY_DEMO_WORLD=false so the nightly rebuild and deploys don't bring the demo agencies back.
 */
class DemoEmptyStartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // The schedule is read when the app boots, so the setting is switched before that.
        foreach (['SOLDLY_DEMO' => 'true', 'SOLDLY_DEMO_WORLD' => 'false'] as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        foreach (['SOLDLY_DEMO', 'SOLDLY_DEMO_WORLD'] as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    public function test_no_nightly_rebuild_without_the_demo_world(): void
    {
        $this->assertFalse(config('soldly.demo.world'));
        $commands = collect(app(Schedule::class)->events())->map(fn (Event $e) => (string) $e->command);
        $this->assertFalse($commands->contains(fn (string $c) => str_contains($c, 'soldly:demo:reset')));
    }

    public function test_an_empty_start_still_needs_the_address_typed_when_testers_have_accounts(): void
    {
        config(['soldly.domains.platform' => 'soldsolo.com.au']);
        User::factory()->create(['email' => 'hq@soldsolo.com.au', 'platform_role' => PlatformRole::SuperAdmin]);
        $tester = User::factory()->create(['email' => 'parul@example.com']);

        $this->artisan('soldly:demo:reset --force --include-real --empty')
            ->expectsOutputToContain('run again with --confirm=soldsolo.com.au')
            ->assertFailed();
        $this->assertModelExists($tester);
    }

    public function test_demo_sign_ins_are_not_added_back_when_there_is_no_demo_agency(): void
    {
        $this->artisan('soldly:demo:accounts')->expectsOutputToContain('The demo agency is not there yet')->assertSuccessful();
        $this->assertSame(0, User::query()->count());
    }

    public function test_the_server_scripts_keep_the_demo_agencies_away(): void
    {
        $deploy = (string) file_get_contents(base_path('deploy/docker/deploy.sh'));
        $this->assertSame(2, substr_count($deploy, "! grep -qE '^SOLDLY_DEMO_WORLD=false' .env"));
        $fresh = (string) file_get_contents(base_path('deploy/docker/demo-fresh-start.sh'));
        $this->assertStringContainsString('SOLDLY_DEMO_WORLD=false', $fresh);
        $this->assertStringContainsString('--confirm="$1" $EMPTY', $fresh);
    }
}
