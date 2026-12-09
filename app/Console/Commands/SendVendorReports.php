<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\VendorReports;
use Illuminate\Console\Command;

/** Monday: last week's report to the vendors of every live agency listing on Pro or Network. */
class SendVendorReports extends Command
{
    protected $signature = 'soldly:vendors:weekly-report';

    protected $description = 'Send agency vendors their weekly listing report';

    public function handle(VendorReports $reports): int
    {
        $this->info($reports->sendWeekly().' vendor reports sent.');

        return self::SUCCESS;
    }
}
