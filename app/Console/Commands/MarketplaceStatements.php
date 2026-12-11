<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\MarketplaceReports;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** On the 1st: last month's statements for the Assisted and signboard jobs SoldSolo pays agencies for. */
class MarketplaceStatements extends Command
{
    protected $signature = 'soldly:help:statements {month? : YYYY-MM, default last month}';

    protected $description = 'Build the monthly Get Help statements of jobs SoldSolo pays agencies for';

    public function handle(MarketplaceReports $reports): int
    {
        $asked = $this->argument('month');
        $month = is_string($asked) && preg_match('/^\d{4}-\d{2}$/', $asked) === 1 ? Carbon::parse($asked.'-01')->startOfMonth() : now()->subMonthNoOverflow()->startOfMonth();
        $this->info($reports->statements($month).' statements for '.$month->format('F Y').'.');

        return self::SUCCESS;
    }
}
