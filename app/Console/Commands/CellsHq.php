<?php

namespace App\Console\Commands;

use App\Domain\Cells\HqSync;
use App\Domain\Cells\ListingIndex;
use App\Domain\Listing\Models\Listing;
use Illuminate\Console\Command;

/**
 * Sprint 49.5: the platform-wide pieces. --push sends HQ settings to every cell (home cell, hourly), --figures
 * copies this cell's daily figures to the directory (every cell, daily), --index rebuilds this cell's part of
 * the listing index.
 */
class CellsHq extends Command
{
    protected $signature = 'soldly:cells:sync {--push : Send HQ settings to every other cell} {--figures : Report this cell\'s figures} {--index : Rebuild this cell\'s listings in the index}';

    protected $description = 'Keep the cells in step: HQ settings, figures and the listing index';

    public function handle(HqSync $sync, ListingIndex $index): int
    {
        if ($this->option('push')) {
            foreach ($sync->push() as $cell => $result) {
                $this->line("Cell {$cell}: {$result}");
            }
        }
        if ($this->option('figures')) {
            $this->info($sync->reportFigures().' days of figures reported.');
        }
        if ($this->option('index')) {
            $count = 0;
            Listing::acrossAgencies()->with('photos')->orderBy('id')->chunkById(500, function ($listings) use ($index, &$count): void {
                foreach ($listings as $listing) {
                    $index->put($listing);
                    $count++;
                }
            });
            $this->info("{$count} listings indexed.");
        }

        return self::SUCCESS;
    }
}
