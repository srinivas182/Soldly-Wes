<?php

namespace App\Console\Commands;

use App\Domain\Cells\Move\AgencyExport;
use App\Domain\Cells\Move\MoveFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Step 1 of moving an agency (Sprint 49.4), in the cell it is leaving: pauses its changes and writes the
 * move file. --cancel lifts the pause if the move is called off.
 */
class CellsExportAgency extends Command
{
    protected $signature = 'soldly:cells:export-agency {agency : The agency id} {--cancel : Call the move off and lift the pause}';

    protected $description = 'Pause an agency and write its move file';

    public function handle(AgencyExport $export): int
    {
        $id = (int) $this->argument('agency');
        if ($this->option('cancel')) {
            DB::table('agencies')->where('id', $id)->where('cell_move_status', 'moving')->update(['cell_move_status' => null]);
            $this->info("Agency {$id} can make changes again.");

            return self::SUCCESS;
        }
        DB::table('agencies')->where('id', $id)->whereNull('cell_move_status')->update(['cell_move_status' => 'moving']);
        $data = $export->collect($id);
        $path = MoveFile::write($data, $id);
        $rows = array_sum(array_map('count', $data['owned']));
        $this->info("Agency {$id} is paused for changes. {$rows} rows in ".count($data['owned']).' tables, '.count($data['manifest']['files']).' files, plus '.array_sum(array_map('count', $data['needed'])).' linked records.');
        $this->line("Move file: {$path}");
        $this->line("Next, in the new cell: php artisan soldly:cells:import-agency {$path}");

        return self::SUCCESS;
    }
}
