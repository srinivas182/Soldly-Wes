<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Checks an import against its files once everything, listings included, has come in (Sprint 34.2). */
class VerifyMoveImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong, SerializesModels;

    public int $timeout = 1800;

    public function __construct(public int $importId, public int $attempt = 1)
    {
        $this->runLong();
    }

    public function handle(MoveImports $imports): void
    {
        $import = MoveImport::query()->find($this->importId);
        if ($import === null || $import->status !== 'done') {
            return;
        }
        if (! $imports->verify($import) && $this->attempt < 240) {
            self::dispatch($this->importId, $this->attempt + 1)->delay(now()->addSeconds(30)); // listings still coming in
        }
    }
}
