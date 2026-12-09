<?php

namespace App\Console\Commands;

use App\Domain\Esign\EsignUsage;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Verification\IdCheckUsage;
use Illuminate\Console\Command;

/** On the 1st: add last month's SMS, WhatsApp and buyer ID checks beyond each agency's allowance to its next invoice. */
class BillMessages extends Command
{
    protected $signature = 'soldly:messaging:bill {period? : Month to bill, e.g. 2026-12 (default: last month)}';

    protected $description = 'Bill agencies for messages beyond their plan allowance';

    public function handle(MessageUsage $usage, IdCheckUsage $checks, EsignUsage $esign): int
    {
        $period = (string) ($this->argument('period') ?? now()->setTimezone('Australia/Sydney')->subMonthNoOverflow()->format('Y-m'));
        $this->info($usage->bill($period)." agencies billed for {$period}.");
        $this->info($checks->bill($period)." agencies billed for ID checks in {$period}.");
        $this->info($esign->bill($period)." agencies billed for e-signing in {$period}.");

        return self::SUCCESS;
    }
}
