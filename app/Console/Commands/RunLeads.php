<?php

namespace App\Console\Commands;

use App\Domain\Leads\LeadRouter;
use Illuminate\Console\Command;

/** Leads not answered within the reply target move to the next agent. */
class RunLeads extends Command
{
    protected $signature = 'soldly:leads:run';

    protected $description = 'Move unanswered leads to the next agent';

    public function handle(LeadRouter $router): int
    {
        $this->info($router->tick().' leads moved on.');

        return self::SUCCESS;
    }
}
