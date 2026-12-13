<?php

namespace App\Console\Commands;

use App\Domain\Leads\AppraisalMatches;
use Illuminate\Console\Command;

/** Tells owners when no agent has accepted yet, and closes week-old requests (Sprint 29.5). */
class AppraisalMatchesTick extends Command
{
    protected $signature = 'soldly:appraisal-matches:tick';

    protected $description = 'Tell owners nobody has accepted their appraisal request yet, and close old requests';

    public function handle(AppraisalMatches $matches): int
    {
        $result = $matches->tick();
        $this->info("Owners told: {$result['told']}. Requests closed: {$result['closed']}.");

        return self::SUCCESS;
    }
}
