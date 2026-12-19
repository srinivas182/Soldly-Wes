<?php

namespace Tests\Feature\Cells;

use App\Domain\Agency\Models\Agency;
use App\Domain\Cells\Release\ReleaseGate;
use App\Domain\Cells\Release\RequestHealth;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Sprint 49.6: wave releases with a health gate, two-step database changes, and the load-test cell. */
class WaveReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
    }

    public function test_page_times_and_errors_are_counted_per_minute(): void
    {
        $health = app(RequestHealth::class);
        foreach (range(1, 95) as $i) {
            $health->record(200, 80);
        }
        foreach (range(1, 4) as $i) {
            $health->record(200, 700);
        }
        $health->record(500, 3000);

        $f = $health->summary(5);
        $this->assertSame(100, $f['requests']);
        $this->assertSame(1, $f['errors']);
        $this->assertSame(0.01, $f['error_rate']);
        $this->assertSame(100, $f['p95_ms'], '95 of 100 pages were under 100 ms.');
        $this->assertNull(RequestHealth::percentile([0, 0, 0, 0, 0, 0, 0], 0.95));
    }

    public function test_the_gate_passes_a_healthy_cell_and_fails_one_with_errors_or_slow_pages(): void
    {
        $health = app(RequestHealth::class);
        foreach (range(1, 100) as $i) {
            $health->record(200, 120);
        }
        $this->assertTrue(app(ReleaseGate::class)->check(5)['passed']);

        foreach (range(1, 10) as $i) {
            $health->record(503, 200);
        }
        $result = app(ReleaseGate::class)->check(5);
        $this->assertFalse($result['passed']);
        $this->assertStringContainsString('of requests failed', $result['reasons'][0]);

        $this->artisan('soldly:cells:release-health --minutes=5')->expectsOutputToContain('Failed the health gate')->assertFailed();
    }

    public function test_slow_pages_and_failed_jobs_fail_the_gate(): void
    {
        $health = app(RequestHealth::class);
        foreach (range(1, 100) as $i) {
            $health->record(200, 2000);
        }
        $this->assertStringContainsString('95% of pages took up to 2500 ms', implode(' ', app(ReleaseGate::class)->check(5)['reasons']));

        config(['cache.default' => 'array']);
        app()->forgetInstance('cache');
        foreach (range(1, 6) as $i) {
            DB::table('failed_jobs')->insert(['uuid' => (string) $i, 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        }
        $this->assertStringContainsString('6 jobs failed', implode(' ', app(ReleaseGate::class)->check(5)['reasons']));
    }

    public function test_every_request_is_counted_for_the_gate_except_health_checks(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->get('/login')->assertOk();
        $this->get('/health');
        $this->assertSame(1, app(RequestHealth::class)->summary(2)['requests']);
    }

    public function test_a_cells_release_is_recorded_for_admin_cells(): void
    {
        DB::table('cells')->updateOrInsert(['id' => '1'], ['name' => 'Cell 1', 'status' => 'active', 'wave' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan("soldly:cells:release-report 1 c4f5549abc rolled_back --note='failed the health gate after 5 minutes'")->assertSuccessful();
        $cell = DB::table('cells')->where('id', '1')->first();
        $this->assertSame('rolled_back', $cell->release_status);
        $this->assertSame('c4f5549abc', $cell->release_tag);

        $this->artisan('soldly:cells:release-report 1 x nonsense')->assertFailed();
        $this->artisan('soldly:cells:release-report 9 x live')->assertFailed();

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/cells')->assertOk()
            ->assertInertia(fn ($page) => $page->where('cells.0.release.status', 'rolled_back')->where('cells.0.release.note', 'failed the health gate after 5 minutes'));
    }

    public function test_releases_go_wave_by_wave_and_a_failing_cell_rolls_back_and_stops_the_release(): void
    {
        $script = base_path('deploy/cell/release-waves.sh');
        $env = ['DRY_RUN' => '1', 'CELLS_CONF' => base_path('deploy/cell/cells.conf.example'), 'FAKE_PREVIOUS' => 'old111'];

        $ok = new Process(['bash', $script, 'new222'], null, $env);
        $ok->run();
        $this->assertSame(0, $ok->getExitCode(), $ok->getErrorOutput());
        $out = $ok->getOutput();
        $this->assertTrue(strpos($out, 'Wave 0: c0') < strpos($out, 'Wave 1: c1') && strpos($out, 'Wave 1: c1') < strpos($out, 'Wave 2: c2 c3'));
        $this->assertStringContainsString('cell c1: watching (watched for 30 minutes)', $out);
        $this->assertStringContainsString('Release new222 is live on every cell.', $out);

        $bad = new Process(['bash', $script, 'new222'], null, $env + ['FAKE_FAIL' => 'c1']);
        $bad->run();
        $this->assertSame(1, $bad->getExitCode());
        $out = $bad->getOutput();
        $this->assertStringContainsString('cell c1 failed (failed the health gate after 5 minutes): going back to old111', $out);
        $this->assertStringContainsString('cell c1: rolled_back', $out);
        $this->assertStringNotContainsString('Wave 2', $out, 'A bad release never reaches the other customer cells.');
    }

    public function test_database_changes_from_now_on_are_two_step(): void
    {
        // A release must work with the code before it, so a wave can stop or roll back: add first,
        // remove in a later release. Removing or renaming in up() needs a "two-step:" note saying
        // which earlier release stopped using it.
        foreach (File::files(database_path('migrations')) as $file) {
            if (strcmp($file->getFilename(), '2027_05_24') < 0) {
                continue;
            }
            $code = $file->getContents();
            $up = preg_match('/function up\(\)[^{]*\{(.*?)\n    \}\n/s', $code, $m) === 1 ? $m[1] : $code;
            if (preg_match('/dropColumn|renameColumn|dropTable|dropIfExists|renameTable|->change\(\)/', $up) === 1) {
                $this->assertStringContainsString('two-step:', $code, $file->getFilename().' removes or renames something; add a "two-step:" note naming the release that stopped using it.');
            }
        }
        $this->assertTrue(true);
    }

    public function test_the_load_test_cell_is_filled_only_when_set_up_for_it(): void
    {
        config(['soldly.loadtest' => false]);
        $this->artisan('soldly:loadtest:seed --agencies=2')->assertFailed();

        config(['soldly.loadtest' => true]);
        $this->artisan('soldly:loadtest:seed --agencies=2 --agents=2 --listings=3')->assertSuccessful();
        $this->artisan('soldly:loadtest:seed --agencies=2 --agents=2 --listings=3')->assertSuccessful(); // safe to run again

        $this->assertSame(2, Agency::query()->where('email', 'like', '%.load.test')->count());
        $this->assertSame(6, Listing::acrossAgencies()->count());
        $agent = User::query()->where('email', 'agent1@a1.load.test')->firstOrFail();
        $this->assertTrue(password_verify('password', (string) $agent->password));
        $this->actingAs($agent)->get('/agent')->assertOk();

        User::factory()->create(['email' => 'someone@example.com']);
        $this->artisan('soldly:loadtest:seed --agencies=3')->assertFailed();
    }
}
