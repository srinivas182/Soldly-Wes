<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Brings a previewed import in, in the background (Sprint 34.2). */
class RunMoveImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $importId)
    {
        $this->runLong();
    }

    public function handle(MoveImports $imports): void
    {
        $import = MoveImport::query()->find($this->importId);
        if ($import !== null && $import->status === 'importing') {
            $imports->run($import);
        }
    }
}
