<?php

namespace App\Console\Commands;

use App\Domain\Site\SiteStarter;
use Illuminate\Console\Command;

/**
 * Runs on every deploy. Until Sprint 29.2 it published the agency landing page as the builder
 * home page (Sprint 19.6); now the main site has its own home, it takes that untouched starter
 * page off the site instead. The owner's own changed page is never touched.
 */
class SiteStarterCommand extends Command
{
    protected $signature = 'soldly:site:starter';

    protected $description = 'Take the untouched agency starter home page off the main site (Sprint 29.2); a home page the owner changed is kept';

    public function handle(SiteStarter $starter): int
    {
        $this->info($starter->retireAgencyHome()
            ? 'The agency starter home page was taken off the main site (kept as a draft). The main site home and /for-agents show instead.'
            : 'Nothing to change.');

        return self::SUCCESS;
    }
}
