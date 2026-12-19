<?php

namespace App\Domain\Cells\Release;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sprint 49.6: how this cell is doing, minute by minute, for the release health gate. Counts requests,
 * server errors (5xx) and how long pages took (in buckets, so a 95th percentile can be worked out),
 * kept for two hours in the cache. Cheap: a few cache increments per request.
 */
class RequestHealth
{
    /** Upper edges of the timing buckets, in milliseconds; the last bucket is everything slower. */
    public const BUCKETS = [100, 250, 500, 1000, 2500, 5000];

    private const KEEP_SECONDS = 7200;

    public function record(int $status, float $milliseconds, ?Carbon $at = null): void
    {
        $minute = ($at ?? now())->utc()->format('YmdHi');
        try {
            $this->bump("{$minute}:requests");
            if ($status >= 500) {
                $this->bump("{$minute}:errors");
            }
            $this->bump("{$minute}:b".$this->bucket($milliseconds));
        } catch (Throwable) {
            // Never let health counting break a page.
        }
    }

    /**
     * The last $minutes, added up.
     *
     * @return array{minutes: int, requests: int, errors: int, error_rate: float, p95_ms: int|null, failed_jobs: int}
     */
    public function summary(int $minutes): array
    {
        $requests = 0;
        $errors = 0;
        $buckets = array_fill(0, count(self::BUCKETS) + 1, 0);
        for ($i = 0; $i < $minutes; $i++) {
            $minute = now()->utc()->subMinutes($i)->format('YmdHi');
            $requests += (int) Cache::get("release-health:{$minute}:requests", 0);
            $errors += (int) Cache::get("release-health:{$minute}:errors", 0);
            foreach (array_keys($buckets) as $b) {
                $buckets[$b] += (int) Cache::get("release-health:{$minute}:b{$b}", 0);
            }
        }

        return [
            'minutes' => $minutes,
            'requests' => $requests,
            'errors' => $errors,
            'error_rate' => $requests === 0 ? 0.0 : round($errors / $requests, 4),
            'p95_ms' => self::percentile($buckets, 0.95),
            'failed_jobs' => $this->failedJobs($minutes),
        ];
    }

    /**
     * The upper edge of the bucket the percentile falls in (null when nothing was counted). The slowest
     * bucket reports twice the last edge.
     *
     * @param  list<int>  $buckets
     */
    public static function percentile(array $buckets, float $p): ?int
    {
        $total = array_sum($buckets);
        if ($total === 0) {
            return null;
        }
        $seen = 0;
        foreach ($buckets as $i => $n) {
            $seen += $n;
            if ($seen >= $p * $total) {
                return self::BUCKETS[$i] ?? self::BUCKETS[count(self::BUCKETS) - 1] * 2;
            }
        }

        return self::BUCKETS[count(self::BUCKETS) - 1] * 2;
    }

    private function bucket(float $milliseconds): int
    {
        foreach (self::BUCKETS as $i => $edge) {
            if ($milliseconds <= $edge) {
                return $i;
            }
        }

        return count(self::BUCKETS);
    }

    private function bump(string $key): void
    {
        $key = 'release-health:'.$key;
        Cache::add($key, 0, self::KEEP_SECONDS);
        Cache::increment($key);
    }

    private function failedJobs(int $minutes): int
    {
        try {
            return DB::table('failed_jobs')->where('failed_at', '>=', now()->subMinutes($minutes))->count();
        } catch (Throwable) {
            return 0;
        }
    }
}
