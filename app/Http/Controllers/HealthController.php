<?php

namespace App\Http\Controllers;

use App\Domain\Cells\Cell;
use App\Domain\Shared\Security\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Readiness check for load balancers and uptime monitors.
 * Returns 200 when every dependency answers, 503 otherwise. No secrets or error details.
 * Launch warnings (bot protection, legal review) are listed but do not change the status.
 */
class HealthController extends Controller
{
    public function __invoke(Turnstile $turnstile): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function (): void {
                $key = 'health:'.Str::random(8);
                Cache::put($key, 'ok', 10);
                throw_unless(Cache::pull($key) === 'ok', \RuntimeException::class);
            }),
            'storage' => $this->check(function (): void {
                $path = 'health/'.Str::random(8).'.txt';
                Storage::disk('local')->put($path, 'ok');
                Storage::disk('local')->delete($path);
            }),
        ];

        $healthy = ! in_array('fail', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            // Which cell answered (Sprint 49.2), for the router's and the release waves' health gates.
            'cell' => Cell::id(),
            'checks' => $checks,
            // Settings that must be in place before launch. They do not fail the health check.
            'warnings' => array_values(array_filter([
                $turnstile->enabled() ? null : 'bot_protection_not_configured',
                config('soldly.legal.reviewed') ? null : 'legal_pages_not_reviewed',
            ])),
            // Sprint 22.3: background work and backups. Reported, but they do not change the status,
            // so a deploy is never rolled back just because the scheduler has not run yet.
            'operations' => $this->operations(),
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }

    /**
     * @return array{scheduler: string, failed_jobs_last_hour: int, backup: string, backup_note?: string}
     */
    private function operations(): array
    {
        // The Redis cache hands numbers back as text, so accept "1765843200" as well as 1765843200
        // (before this, a running scheduler always showed as "unknown" in production).
        $beat = Cache::get(self::HEARTBEAT);
        $scheduler = ! is_numeric($beat) ? 'unknown' : (now()->getTimestamp() - (int) $beat <= 300 ? 'ok' : 'stale');

        $failed = 0;
        try {
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();
        } catch (Throwable) {
            // no failed_jobs table: nothing to report
        }

        $backup = 'unknown';
        $note = null;
        $file = (string) config('soldly.backups.status_file');
        if ($file !== '' && is_readable($file)) {
            $status = json_decode((string) file_get_contents($file), true);
            $at = is_array($status) && is_string($status['finished_at'] ?? null) ? strtotime($status['finished_at']) : false;
            $backup = $at !== false && ($status['ok'] ?? false) === true && now()->getTimestamp() - $at <= 30 * 3600 ? 'ok' : 'stale';
            // The backup script's own short note (e.g. "backup failed at line 27"), never a path or a secret.
            if ($backup !== 'ok' && is_array($status)) {
                $note = mb_substr(preg_replace('/[^A-Za-z0-9 .,:()_-]/', '', (string) ($status['message'] ?? '')) ?? '', 0, 120)
                    .($at !== false ? ' (last run '.gmdate('Y-m-d H:i', $at).' UTC)' : '');
            }
        }

        $operations = ['scheduler' => $scheduler, 'failed_jobs_last_hour' => $failed, 'backup' => $backup];
        if ($note !== null) {
            $operations['backup_note'] = $note;
        }

        return $operations;
    }

    /** Set every minute by the scheduler (routes/console.php). */
    public const HEARTBEAT = 'health:scheduler';

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable) {
            return 'fail';
        }
    }
}
