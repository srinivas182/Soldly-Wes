<?php

namespace App\Console\Commands;

use App\Domain\Cells\Directory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Sprint 49.6: records how a cell's release went in the cell directory, for Admin → Cells. Run by
 * deploy/cell/release-waves.sh on the home cell.
 */
class CellsReleaseReport extends Command
{
    public const STATUSES = ['deploying', 'watching', 'live', 'rolled_back', 'failed'];

    protected $signature = 'soldly:cells:release-report {cell} {tag} {status} {--note=}';

    protected $description = 'Record a cell\'s release status (deploying, watching, live, rolled_back, failed)';

    public function handle(Directory $directory): int
    {
        $status = (string) $this->argument('status');
        if (! in_array($status, self::STATUSES, true)) {
            $this->error('Status must be one of: '.implode(', ', self::STATUSES).'.');

            return self::FAILURE;
        }
        $updated = $directory->connection()->table('cells')->where('id', (string) $this->argument('cell'))->update([
            'release_tag' => substr((string) $this->argument('tag'), 0, 64),
            'release_status' => $status,
            'release_note' => $this->option('note') !== null ? substr((string) $this->option('note'), 0, 255) : null,
            'released_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::forget('cells:all');
        if ($updated === 0) {
            $this->error('No cell with that id in the directory.');

            return self::FAILURE;
        }
        $this->info("Cell {$this->argument('cell')}: {$status}.");

        return self::SUCCESS;
    }
}
