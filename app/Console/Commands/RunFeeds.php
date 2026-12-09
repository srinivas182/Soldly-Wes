<?php

namespace App\Console\Commands;

use App\Domain\Feeds\ExchangeRates;
use App\Domain\Feeds\ScheduledFeeds;
use Illuminate\Console\Command;

/** Runs scheduled feeds that are due (Sprint 13.3); with --rates, refreshes the RBA rate. */
class RunFeeds extends Command
{
    protected $signature = 'soldly:feeds:run {--rates : Refresh the Reserve Bank exchange rate instead}';

    protected $description = 'Run scheduled feeds that are due';

    public function handle(ScheduledFeeds $feeds, ExchangeRates $rates): int
    {
        if ($this->option('rates')) {
            $rate = $rates->refresh();
            $this->info($rate !== null ? "1 AUD = {$rate} USD" : 'The Reserve Bank rate couldn’t be read; the last one is kept.');

            return self::SUCCESS;
        }
        $this->info($feeds->due().' feeds ran.');

        return self::SUCCESS;
    }
}
