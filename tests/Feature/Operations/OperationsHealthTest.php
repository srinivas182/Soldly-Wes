<?php

namespace Tests\Feature\Operations;

use App\Http\Controllers\HealthController;
use App\Support\ErrorAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Transport\ArrayTransport;
use Tests\TestCase;

/** Sprint 22.3: the health page reports background work and backups; errors email the team. */
class OperationsHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_reports_the_scheduler_failed_jobs_and_the_backup_without_failing_the_status(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'backup');
        config(['soldly.backups.status_file' => $file]);
        file_put_contents($file, json_encode(['ok' => true, 'finished_at' => now()->subHours(3)->toIso8601String()]));

        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')
            ->assertJsonPath('operations.scheduler', 'unknown')->assertJsonPath('operations.backup', 'ok')->assertJsonPath('operations.failed_jobs_last_hour', 0);

        Cache::forever(HealthController::HEARTBEAT, now()->subMinute()->getTimestamp());
        DB::table('failed_jobs')->insert(['uuid' => 'a1', 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        $this->getJson('/health')->assertJsonPath('operations.scheduler', 'ok')->assertJsonPath('operations.failed_jobs_last_hour', 1);

        // Stale scheduler and an old backup are reported, but the site is still "ok" (no rollback).
        Cache::forever(HealthController::HEARTBEAT, now()->subMinutes(20)->getTimestamp());
        file_put_contents($file, json_encode(['ok' => true, 'finished_at' => now()->subDays(2)->toIso8601String()]));
        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')
            ->assertJsonPath('operations.scheduler', 'stale')->assertJsonPath('operations.backup', 'stale');
        unlink($file);
    }

    public function test_a_heartbeat_stored_as_text_counts_and_a_failed_backup_says_why(): void
    {
        // Redis returns numbers as text: a running scheduler must still read "ok".
        Cache::forever(HealthController::HEARTBEAT, (string) now()->subMinute()->getTimestamp());
        $this->getJson('/health')->assertJsonPath('operations.scheduler', 'ok')->assertJsonMissingPath('operations.backup_note');

        $file = tempnam(sys_get_temp_dir(), 'backup');
        config(['soldly.backups.status_file' => $file]);
        file_put_contents($file, json_encode(['ok' => false, 'finished_at' => '2026-12-15T16:30:05Z', 'message' => 'backup failed at line 27 <script>/opt/x']));
        $this->getJson('/health')->assertOk()
            ->assertJsonPath('operations.backup', 'stale')
            ->assertJsonPath('operations.backup_note', 'backup failed at line 27 scriptoptx (last run 2026-12-15 16:30 UTC)');

        file_put_contents($file, json_encode(['ok' => true, 'finished_at' => now()->subHour()->toIso8601String(), 'message' => 'saved']));
        $this->getJson('/health')->assertJsonPath('operations.backup', 'ok')->assertJsonMissingPath('operations.backup_note');
        unlink($file);
    }

    public function test_errors_email_the_team_once_an_hour_and_ordinary_refusals_do_not(): void
    {
        config(['mail.default' => 'array', 'soldly.alerts.enabled' => true, 'soldly.alerts.email' => 'alerts@example.test']);

        $error = new RuntimeException('Portal feed broke');
        ErrorAlerts::report($error);
        ErrorAlerts::report($error); // the same error again within the hour: not sent
        ErrorAlerts::report(new NotFoundHttpException);
        ErrorAlerts::report(ValidationException::withMessages(['x' => 'y']));

        /** @var ArrayTransport $transport */
        $transport = app('mailer')->getSymfonyTransport();
        $sent = $transport->messages();
        $this->assertCount(1, $sent);
        $email = $sent->first()->getOriginalMessage();
        $this->assertStringContainsString('Portal feed broke', (string) $email->getSubject());
        $this->assertSame('alerts@example.test', $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('RuntimeException: Portal feed broke', $email->getTextBody());
    }

    public function test_alerts_are_off_unless_enabled(): void
    {
        config(['mail.default' => 'array', 'soldly.alerts.enabled' => false, 'soldly.alerts.email' => 'alerts@example.test']);
        ErrorAlerts::report(new RuntimeException('Not sent'));
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
    }
}
