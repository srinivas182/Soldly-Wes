<?php

namespace App\Console\Commands;

use App\Domain\Analytics\PlatformMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 15A.1: records yesterday (Sydney) with today's "now" figures; the first run, or --backfill,
 * also fills the past months from records that carry dates.
 */
class MetricsSnapshot extends Command
{
    protected $signature = 'soldly:metrics:snapshot {--backfill= : Fill this many past months of days that have no row}';

    protected $description = 'Record the daily platform figures for Admin → Revenue and growth';

    public function handle(PlatformMetrics $metrics): int
    {
        $months = $this->option('backfill');
        if ($months === null && ! DB::table('platform_metrics')->exists()) {
            $months = 12; // the first run fills a year of history
        }
        if ($months !== null) {
            $added = $metrics->backfill(max(1, min(36, (int) $months)));
            $this->info("Filled {$added} past day(s) from history.");
        }

        $yesterday = CarbonImmutable::now(PlatformMetrics::TIMEZONE)->subDay();
        $metrics->snapshot($yesterday, withNow: true);
        $this->info('Recorded '.$yesterday->toDateString().'.');

        return self::SUCCESS;
    }
}
