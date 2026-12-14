<?php

namespace App\Console\Commands;

use App\Domain\Academy\StarterCourses;
use Illuminate\Console\Command;

/** Installs HQ's starter Academy courses the first time (Sprint 41.1). Safe to run on every deploy. */
class AcademyStarterCommand extends Command
{
    protected $signature = 'soldly:academy:starter';

    protected $description = 'Add the starter Academy courses when HQ has none yet';

    public function handle(StarterCourses $starter): int
    {
        $added = $starter->install();
        $this->info($added > 0 ? "Added {$added} starter courses." : 'HQ already has courses; nothing to add.');

        return self::SUCCESS;
    }
}
