<?php

namespace App\Console\Commands;

use App\Domain\Buyer\Alerts;
use Illuminate\Console\Command;

/** Asks about searches nobody has opened for a year, and stops them if there is no answer. */
class AlertHygiene extends Command
{
    protected $signature = 'soldly:alerts:hygiene';

    protected $description = 'Ask about, then stop, buyer alerts nobody has opened for a year';

    public function handle(Alerts $alerts): int
    {
        $result = $alerts->hygiene();
        $this->info("{$result['asked']} buyers asked, {$result['stopped']} searches stopped.");

        return self::SUCCESS;
    }
}
