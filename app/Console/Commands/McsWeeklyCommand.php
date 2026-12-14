<?php

namespace App\Console\Commands;

use App\Domain\Mcs\McsResults;
use Illuminate\Console\Command;

/** MCS results: decide A/B tests daily, and email HQ a summary on Mondays (Sprint 35.5). */
class McsWeeklyCommand extends Command
{
    protected $signature = 'soldly:mcs:results {--email : send HQ the weekly summary}';

    protected $description = 'Decide MCS card A/B tests, and optionally email HQ the weekly summary';

    public function handle(McsResults $results): int
    {
        $decided = $results->decideTests();
        $this->info(count($decided).' A/B tests decided.');
        if ($this->option('email')) {
            $this->info('Summary sent to '.$results->sendWeekly().' people.');
        }

        return self::SUCCESS;
    }
}
