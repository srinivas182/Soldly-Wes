<?php

namespace App\Domain\Cells\Release;

/**
 * Sprint 49.6: does this cell pass the health gate after a release? Used between waves and while the
 * first customer cell is watched for 30 minutes.
 */
class ReleaseGate
{
    public function __construct(private readonly RequestHealth $health) {}

    /**
     * @return array{passed: bool, reasons: list<string>, figures: array{minutes: int, requests: int, errors: int, error_rate: float, p95_ms: int|null, failed_jobs: int}}
     */
    public function check(int $minutes): array
    {
        $f = $this->health->summary($minutes);
        $gate = (array) config('cell.release_gate');
        $reasons = [];
        $busy = $f['requests'] >= (int) ($gate['min_requests'] ?? 50);
        if ($busy && $f['error_rate'] > (float) ($gate['max_error_rate'] ?? 0.01)) {
            $reasons[] = sprintf('%.1f%% of requests failed (limit %.1f%%)', $f['error_rate'] * 100, (float) $gate['max_error_rate'] * 100);
        }
        if (! $busy && $f['errors'] > 5) {
            $reasons[] = "{$f['errors']} server errors in {$minutes} minutes on a quiet cell";
        }
        if ($busy && $f['p95_ms'] !== null && $f['p95_ms'] > (int) ($gate['max_p95_ms'] ?? 1000)) {
            $reasons[] = "95% of pages took up to {$f['p95_ms']} ms (limit {$gate['max_p95_ms']} ms)";
        }
        if ($f['failed_jobs'] > (int) ($gate['max_failed_jobs'] ?? 5)) {
            $reasons[] = "{$f['failed_jobs']} jobs failed (limit {$gate['max_failed_jobs']})";
        }

        return ['passed' => $reasons === [], 'reasons' => $reasons, 'figures' => $f];
    }
}
