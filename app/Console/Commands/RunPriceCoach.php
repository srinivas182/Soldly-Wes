<?php

namespace App\Console\Commands;

use App\Domain\Listing\Coach\PriceSpeedCoach;
use Illuminate\Console\Command;

/** Sprint 16.1: the coach's Monday check for every live sale, or (--alerts) the daily stale-listing alerts. */
class RunPriceCoach extends Command
{
    protected $signature = 'soldly:coach {--alerts}';

    protected $description = 'Run the price and speed coach';

    public function handle(PriceSpeedCoach $coach): int
    {
        $this->info($this->option('alerts') ? $coach->staleAlerts().' stale-listing alerts sent.' : $coach->weekly().' listings checked.');

        return self::SUCCESS;
    }
}
