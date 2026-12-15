<?php

namespace App\Console\Commands;

use App\Domain\Academy\StarterCourses;
use Illuminate\Console\Command;

/** Installs HQ's starter Academy courses the first time and upgrades unedited ones (Sprints 41.1, 42.1). Safe on every deploy. */
class AcademyStarterCommand extends Command
{
    protected $signature = 'soldly:academy:starter';

    protected $description = 'Add or upgrade the starter Academy courses';

    public function handle(StarterCourses $starter): int
    {
        $done = $starter->sync();
        $this->info("Starter courses added: {$done['added']}, upgraded: {$done['upgraded']}.");

        return self::SUCCESS;
    }
}
