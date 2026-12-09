<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\MarketplaceReports;
use Illuminate\Console\Command;

/** Nightly: where each Get Help agency ranks in each suburb, for agency reports. */
class MarketplaceSnapshot extends Command
{
    protected $signature = 'soldly:help:snapshot';

    protected $description = 'Record where each Get Help agency ranks, suburb by suburb';

    public function handle(MarketplaceReports $reports): int
    {
        $this->info($reports->snapshot().' ranking rows recorded.');

        return self::SUCCESS;
    }
}
