<?php

namespace App\Console\Commands;

use App\Domain\Cells\Cell;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Starts this cell's row numbers in its own range (Sprint 49.4): cell 2 from 2,000,000,000,000 and so on,
 * so an agency moved between cells keeps every id. Run once when a cell is made; safe to run again.
 */
class CellsIdRange extends Command
{
    public const RANGE = 1_000_000_000_000;

    protected $signature = 'soldly:cells:id-range {--only= : One sequence (for checks)} {--dry-run : Show what would change}';

    protected $description = 'Start this cell\'s ids in its own range';

    public function handle(): int
    {
        if (($tag = Cell::tag()) === null) {
            $this->info('This is the home cell: its ids start from 1. Nothing to do.');

            return self::SUCCESS;
        }
        $start = (int) $tag * self::RANGE;
        $changed = 0;
        foreach (DB::select("select sequencename, coalesce(last_value, 0) as last_value from pg_sequences where schemaname = 'public'") as $seq) {
            if (is_string($only = $this->option('only')) && $only !== '' && $seq->sequencename !== $only) {
                continue;
            }
            if ((int) $seq->last_value < $start) {
                if (! $this->option('dry-run')) {
                    DB::select('select setval(?, ?, false)', ['public.'.$seq->sequencename, $start]);
                }
                $changed++;
            }
        }
        $this->info("Cell {$tag}: {$changed} id sequences now start at ".number_format($start).'.');

        return self::SUCCESS;
    }
}
