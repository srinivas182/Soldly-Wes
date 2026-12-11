<?php

namespace App\Domain\Listing\Import;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Runs a confirmed Switch to SoldSolo import in the background. */
class RunListingImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly int $importId) {}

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
