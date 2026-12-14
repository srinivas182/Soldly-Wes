<?php

namespace App\Console\Commands;

use App\Domain\Ideas\Rewards;
use Illuminate\Console\Command;

/** AI credits last 12 months; the history records the ones that run out (Sprint 35.2). */
class ExpireCredits extends Command
{
    protected $signature = 'soldly:credits:expire';

    protected $description = 'Expire AI credits past their date';

    public function handle(Rewards $rewards): int
    {
        $this->info('Expired '.$rewards->expire().' credit grants.');

        return self::SUCCESS;
    }
}
