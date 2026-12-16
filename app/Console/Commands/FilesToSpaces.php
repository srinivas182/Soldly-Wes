<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Sprint 49.1: copies the uploaded files on this server (storage/app/private and storage/app/public)
 * to the cell's folder on Spaces, before switching FILES_ON_SPACES on. Safe to run again: files
 * already there with the same size are skipped. Private files stay private; public files are public.
 */
class FilesToSpaces extends Command
{
    protected $signature = 'soldly:files:to-spaces {--dry-run : Count what would be copied, copy nothing}';

    protected $description = 'Copy uploaded files from this server to the cell\'s folder on Spaces';

    public function handle(): int
    {
        $cell = (array) config('filesystems.cell');
        $missing = array_filter(['SPACES_KEY' => $cell['key'] ?? null, 'SPACES_SECRET' => $cell['secret'] ?? null, 'SPACES_FILES_BUCKET' => $cell['bucket'] ?? null], fn ($v) => blank($v));
        if ($missing !== []) {
            $this->error('Set '.implode(', ', array_keys($missing)).' first (and SPACES_FILES_BUCKET for a separate files bucket).');

            return self::FAILURE;
        }
        $prefix = (string) ($cell['prefix'] ?? 'cell-1');
        $totals = ['copied' => 0, 'skipped' => 0, 'failed' => 0];
        foreach (['private' => storage_path('app/private'), 'public' => storage_path('app/public')] as $kind => $root) {
            if (! is_dir($root)) {
                continue;
            }
            $target = Storage::build([
                'driver' => 'spaces', 'key' => (string) $cell['key'], 'secret' => (string) $cell['secret'], 'region' => (string) ($cell['region'] ?? 'syd1'),
                'bucket' => (string) $cell['bucket'], 'endpoint' => (string) ($cell['endpoint'] ?? ''), 'root' => "{$prefix}/{$kind}",
                'visibility' => $kind === 'public' ? 'public' : 'private',
            ]);
            /** @var SplFileInfo $file */
            foreach (File::allFiles($root, true) as $file) {
                $path = str_replace('\\', '/', $file->getRelativePathname());
                if ($target->fileExists($path) && $target->size($path) === $file->getSize()) {
                    $totals['skipped']++;

                    continue;
                }
                if ($this->option('dry-run')) {
                    $totals['copied']++;

                    continue;
                }
                $ok = $target->put($path, (string) file_get_contents($file->getPathname()), $kind === 'public' ? 'public' : 'private');
                $totals[$ok ? 'copied' : 'failed']++;
                if (! $ok) {
                    $this->warn("Could not copy {$kind}/{$path}");
                }
            }
        }
        $verb = $this->option('dry-run') ? 'Would copy' : 'Copied';
        $this->info("{$verb} {$totals['copied']} file(s); {$totals['skipped']} already there; {$totals['failed']} failed.");

        return $totals['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
