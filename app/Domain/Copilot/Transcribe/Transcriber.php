<?php

namespace App\Domain\Copilot\Transcribe;

/**
 * Speech to text for voice notes (Sprint 14.5, decision 8): only the agent's own summary after a
 * call or appraisal, never a recorded call.
 */
interface Transcriber
{
    public function available(): bool;

    /** Starts turning audio into text; returns the job's name. @throws TranscribeFailed */
    public function start(string $audio, string $mime, string $name): string;

    /** The text when ready, null while still working. Cleans up the audio once done. @throws TranscribeFailed */
    public function result(string $job): ?string;
}
