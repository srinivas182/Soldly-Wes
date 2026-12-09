<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\SellerReports;
use Illuminate\Console\Command;

/** Monday: last week's report for every private seller with a live listing. */
class SendSellerReports extends Command
{
    protected $signature = 'soldly:sellers:weekly-report';

    protected $description = 'Send private sellers their weekly listing report';

    public function handle(SellerReports $reports): int
    {
        $this->info($reports->sendWeekly().' seller reports sent.');

        return self::SUCCESS;
    }
}
