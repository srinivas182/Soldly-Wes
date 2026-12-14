<?php

namespace App\Console\Commands;

use App\Domain\Mcs\McsResearch;
use Illuminate\Console\Command;

/** Tailored MCS cards: monthly research, and weekly for milestones (Sprint 35.4). */
class McsResearchCommand extends Command
{
    protected $signature = 'soldly:mcs:research {--milestones : only people who just reached a milestone}';

    protected $description = 'Write tailored MCS cards from business facts';

    public function handle(McsResearch $research): int
    {
        $n = $this->option('milestones') ? $research->runMilestones() : $research->runMonthly();
        $this->info("Wrote {$n} cards.");

        return self::SUCCESS;
    }
}
