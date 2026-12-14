<?php

namespace App\Console\Commands;

use App\Domain\Agency\Move\Assist\SupportAccess;
use Illuminate\Console\Command;

/** Ends assisted-move access once its 7 days are up, and emails the principal the summary (Sprint 34.5). */
class ExpireSupportAccess extends Command
{
    protected $signature = 'soldly:support:expire';

    protected $description = 'End support access that has run out';

    public function handle(SupportAccess $access): int
    {
        $this->info('Ended '.$access->expire().' support access grants.');

        return self::SUCCESS;
    }
}
