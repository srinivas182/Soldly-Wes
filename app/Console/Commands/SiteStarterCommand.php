<?php

namespace App\Console\Commands;

use App\Domain\Site\SiteStarter;
use Illuminate\Console\Command;

/**
 * Publishes SoldSolo's home page as a website builder page (Sprint 19.6) if none has been
 * published yet. Safe to run on every deploy: the owner's own page is never replaced.
 */
class SiteStarterCommand extends Command
{
    protected $signature = 'soldly:site:starter';

    protected $description = 'Publish the starter website builder home page for SoldSolo, unless one is already published';

    public function handle(SiteStarter $starter): int
    {
        $page = $starter->publishPlatformHome();
        $this->info($page === null ? 'A home page is already published; nothing changed.' : 'SoldSolo home page published. Edit it in Admin > Website builder.');

        return self::SUCCESS;
    }
}
