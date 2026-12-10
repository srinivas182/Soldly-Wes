<?php

namespace App\Domain\Copilot\Transcribe;

/** Voice notes are off until Amazon Transcribe is set up; agents type their notes instead. */
class NoTranscriber implements Transcriber
{
    public function available(): bool
    {
        return false;
    }

    public function start(string $audio, string $mime, string $name): string
    {
        throw new TranscribeFailed('Voice notes aren’t switched on yet. Type your note instead.');
    }

    public function result(string $job): ?string
    {
        return null;
    }
}
