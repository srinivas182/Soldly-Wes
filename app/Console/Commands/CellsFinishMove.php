<?php

namespace App\Console\Commands;

use App\Domain\Cells\Cell;
use App\Domain\Cells\Directory;
use App\Domain\Cells\Move\AgencyExport;
use App\Domain\Cells\Move\MoveFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Step 3 of moving an agency (Sprint 49.4), back in the cell it left: confirms nothing changed here since
 * the move file was made and the directory now points at the new cell, then marks the agency as moved.
 * Its records stay here, unused, until they are cleared after the agreed period.
 */
class CellsFinishMove extends Command
{
    protected $signature = 'soldly:cells:finish-move {agency : The agency id} {--file= : The move file, to check nothing changed}';

    protected $description = 'Mark an agency as moved to another cell';

    public function handle(AgencyExport $export, Directory $directory): int
    {
        $id = (int) $this->argument('agency');
        $to = $directory->connection()->table('cell_agencies')->where('agency_id', $id)->where('cell_id', '!=', Cell::id())->value('cell_id');
        if ($to === null) {
            $this->error("The directory doesn't show agency {$id} in another cell yet. Run the import first.");

            return self::FAILURE;
        }
        if (is_string($file = $this->option('file')) && $file !== '') {
            $made = MoveFile::read($file)['manifest']['tables'];
            $now = $export->collect($id)['manifest']['tables'];
            unset($made['agencies'], $now['agencies']);
            if ($made != $now) {
                $changed = array_keys(array_filter($now, fn ($t, $name) => ($made[$name] ?? null) != $t, ARRAY_FILTER_USE_BOTH));
                $this->error('Records changed here after the move file was made ('.implode(', ', array_slice($changed, 0, 5)).'). Make the move file again and import it again.');

                return self::FAILURE;
            }
        }
        DB::table('agencies')->where('id', $id)->update(['cell_move_status' => 'moved', 'cell_moved_to' => (string) $to]);
        $members = DB::table('agency_user')->where('agency_id', $id)->pluck('user_id');
        $elsewhere = DB::table('agency_user')->whereIn('user_id', $members)->where('agency_id', '!=', $id)->pluck('user_id')->all();
        foreach (DB::table('users')->whereIn('id', $members)->whereNotIn('id', $elsewhere)->pluck('email') as $email) {
            $directory->forgetPerson((string) $email);
        }
        $this->info("Agency {$id} is now served by cell {$to}. Its records stay here, read-only, until cleared.");

        return self::SUCCESS;
    }
}
