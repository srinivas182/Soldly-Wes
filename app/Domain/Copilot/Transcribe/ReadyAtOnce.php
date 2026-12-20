<?php

namespace App\Domain\Copilot\Transcribe;

/** A transcriber whose text can be ready as soon as start() returns, so callers needn't wait to check (Sprint 50.12). */
interface ReadyAtOnce
{
    public function readyAtOnce(string $job): bool;
}
