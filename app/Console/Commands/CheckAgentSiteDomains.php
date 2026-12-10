<?php

namespace App\Console\Commands;

use App\Domain\Network\AgentSites;
use Illuminate\Console\Command;

/** Network agents' own domains (Sprint 18.2): waiting ones until they work, live ones daily. */
class CheckAgentSiteDomains extends Command
{
    protected $signature = 'soldly:agent-sites:domains';

    protected $description = 'Check network agents\' own domains';

    public function handle(AgentSites $sites): int
    {
        $this->info('Checked: '.$sites->checkDue().'.');

        return self::SUCCESS;
    }
}
