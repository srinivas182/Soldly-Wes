<?php

namespace App\Console\Commands;

use App\Domain\Cells\Move\AgencyImport;
use App\Domain\Cells\Move\MoveFile;
use App\Domain\Shared\Files\SpacesAdapter;
use Illuminate\Console\Command;
use League\Flysystem\Config;
use Throwable;

/**
 * Step 2 of moving an agency (Sprint 49.4), in the cell it is joining: adds its records, checks them,
 * copies its files and switches the directory, so its sites, sign-ins and webhooks come here.
 */
class CellsImportAgency extends Command
{
    protected $signature = 'soldly:cells:import-agency {file : The move file} {--from-prefix= : The old cell\'s folder on Spaces (default cell-<n>)}';

    protected $description = 'Add a moved agency to this cell and switch it over';

    public function handle(AgencyImport $import): int
    {
        $data = MoveFile::read((string) $this->argument('file'));
        try {
            $result = $import->import($data);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Agency {$data['manifest']['agency_id']} is in this cell: {$result['rows']} rows checked, {$result['added']} linked records added, {$result['people_matched']} people matched to existing accounts.");
        $this->copyFiles($data['manifest']['files'] ?? [], (string) ($this->option('from-prefix') ?: 'cell-'.$data['manifest']['from_cell']));
        $this->line("Last, in the old cell: php artisan soldly:cells:finish-move {$data['manifest']['agency_id']} --file={$this->argument('file')}");

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $files
     */
    private function copyFiles(array $files, string $from): void
    {
        $cell = (array) config('filesystems.cell');
        if (! ($cell['on_spaces'] ?? false)) {
            $this->warn(count($files).' files: this cell keeps files on its own server; copy storage/app from the old cell by hand.');

            return;
        }
        $bucket = new SpacesAdapter((string) $cell['bucket'], (string) $cell['key'], (string) $cell['secret'], (string) ($cell['region'] ?? 'syd1'), '', (string) ($cell['endpoint'] ?? ''));
        $to = (string) $cell['prefix'];
        $copied = $missing = 0;
        foreach ($files as $file) {
            foreach (['private', 'public'] as $area) {
                if ($bucket->fileExists("{$from}/{$area}/{$file}")) {
                    $bucket->copy("{$from}/{$area}/{$file}", "{$to}/{$area}/{$file}", new Config(['visibility' => $area === 'public' ? 'public' : 'private']));
                    $copied++;

                    continue 2;
                }
            }
            $missing++;
        }
        $this->info("{$copied} files copied".($missing > 0 ? ", {$missing} not found (already gone in the old cell)" : '').'.');
    }
}
