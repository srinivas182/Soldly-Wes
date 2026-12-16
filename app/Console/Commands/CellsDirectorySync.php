<?php

namespace App\Console\Commands;

use App\Domain\Cells\Cell;
use App\Domain\Cells\DirectorySync;
use Illuminate\Console\Command;

/** Writes this cell's directory entries in full and removes stale ones (Sprint 49.3). Runs nightly. */
class CellsDirectorySync extends Command
{
    protected $signature = 'soldly:cells:directory-sync';

    protected $description = 'Rebuild this cell\'s entries in the cell directory';

    public function handle(DirectorySync $sync): int
    {
        $counts = $sync->rebuild();
        $this->info(sprintf('Cell %s: %d site addresses, %d people, %d agencies; %d stale entries removed.', Cell::id(), $counts['hosts'], $counts['people'], $counts['agencies'], $counts['removed']));

        return self::SUCCESS;
    }
}
