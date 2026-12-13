<?php

namespace App\Console\Commands;

use App\Domain\Leads\AgencyAppraisals;
use App\Domain\Leads\AppraisalMatches;
use Illuminate\Console\Command;

/** Tells owners when no agent has accepted yet, closes week-old requests (Sprint 29.5), and places unclaimed agency requests (Sprint 29.6). */
class AppraisalMatchesTick extends Command
{
    protected $signature = 'soldly:appraisal-matches:tick';

    protected $description = 'Tell owners nobody has accepted their appraisal request yet, and close old requests';

    public function handle(AppraisalMatches $matches, AgencyAppraisals $agencies): int
    {
        $result = $matches->tick();
        $placed = $agencies->tick(); // unclaimed agency requests go to the agency's lead rules (Sprint 29.6)
        $this->info("Owners told: {$result['told']}. Requests closed: {$result['closed']}. Unclaimed requests placed: {$placed}.");

        return self::SUCCESS;
    }
}
