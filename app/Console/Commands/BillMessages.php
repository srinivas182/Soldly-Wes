<?php

namespace App\Console\Commands;

use App\Domain\Messaging\MessageUsage;
use Illuminate\Console\Command;

/** On the 1st: add last month's SMS and WhatsApp beyond each agency's allowance to its next invoice. */
class BillMessages extends Command
{
    protected $signature = 'soldly:messaging:bill {period? : Month to bill, e.g. 2026-12 (default: last month)}';

    protected $description = 'Bill agencies for messages beyond their plan allowance';

    public function handle(MessageUsage $usage): int
    {
        $period = (string) ($this->argument('period') ?? now()->setTimezone('Australia/Sydney')->subMonthNoOverflow()->format('Y-m'));
        $this->info($usage->bill($period)." agencies billed for {$period}.");

        return self::SUCCESS;
    }
}
