<?php

namespace App\Console\Commands;

use App\Domain\Leads\Pipeline;
use Illuminate\Console\Command;

/** Owners are reminded of tomorrow's appraisal. */
class RemindAppraisals extends Command
{
    protected $signature = 'soldly:appraisals:remind';

    protected $description = 'Remind owners of appraisals in the next day';

    public function handle(Pipeline $pipeline): int
    {
        $this->info($pipeline->remind().' reminders sent.');

        return self::SUCCESS;
    }
}
