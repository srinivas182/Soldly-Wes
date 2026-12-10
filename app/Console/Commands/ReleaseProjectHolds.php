<?php

namespace App\Console\Commands;

use App\Domain\Network\Projects\ProjectStock;
use Illuminate\Console\Command;

/** Project lots held past their time go back on sale (Sprint 18.4). */
class ReleaseProjectHolds extends Command
{
    protected $signature = 'soldly:projects:holds';

    protected $description = 'Release project lot holds that have run out';

    public function handle(ProjectStock $stock): int
    {
        $this->info('Holds released: '.$stock->expireHolds().'.');

        return self::SUCCESS;
    }
}
