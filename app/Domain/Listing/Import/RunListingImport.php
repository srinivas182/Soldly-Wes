<?php

namespace App\Domain\Listing\Import;

use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Runs a confirmed Switch to SoldSolo import in the background. */
class RunListingImport implements ShouldQueue
{
    use Queueable, RunsLong;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly int $importId)
    {
        $this->runLong();
    }

    public function handle(ListingImports $imports): void
    {
        $import = ListingImport::query()->whereKey($this->importId)->first();
        if ($import !== null && $import->status === 'importing') {
            $imports->run($import);
        }
    }

    public function failed(Throwable $e): void
    {
        ListingImport::query()->whereKey($this->importId)->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
