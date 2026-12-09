<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\MarketplaceReports;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** On the 1st: last month's statements for the Assisted and signboard jobs Soldly pays agencies for. */
class MarketplaceStatements extends Command
{
    protected $signature = 'soldly:help:statements {month? : YYYY-MM, default last month}';

    protected $description = 'Build the monthly Get Help statements of jobs Soldly pays agencies for';

    public function handle(MarketplaceReports $reports): int
    {
        $month = $this->argument('month') ? Carbon::createFromFormat('Y-m', (string) $this->argument('month'))->startOfMonth() : now()->subMonthNoOverflow()->startOfMonth();
        $this->info($reports->statements($month).' statements for '.$month->format('F Y').'.');

        return self::SUCCESS;
    }
}
