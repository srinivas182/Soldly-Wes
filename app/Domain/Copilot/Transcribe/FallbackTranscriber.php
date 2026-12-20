<?php

namespace App\Domain\Copilot\Transcribe;

/**
 * Tries each speech service in order (Sprint 50.12): OpenAI first, then Amazon Transcribe. A service that isn't
 * set up is skipped; one that refuses a clip hands it to the next. The job name remembers which one took it.
 */
class FallbackTranscriber implements ReadyAtOnce, Transcriber
{
    /** @param  array<string, Transcriber>  $services  in order, keyed by a short name */
    public function __construct(private readonly array $services) {}

    public function available(): bool
    {
        foreach ($this->services as $service) {
            if ($service->available()) {
                return true;
            }
        }

        return false;
    }

    public function start(string $audio, string $mime, string $name): string
    {
        $last = null;
        foreach ($this->services as $key => $service) {
            if (! $service->available()) {
                continue;
            }
            try {
                return $key.':'.$service->start($audio, $mime, $name);
            } catch (TranscribeFailed $e) {
                $last = $e; // try the next service
            }
        }

        throw $last ?? new TranscribeFailed('Speaking isn’t switched on yet. Type instead.');
    }

    public function result(string $job): ?string
    {
        [$service, $inner] = $this->split($job);

        return $service->result($inner);
    }

    public function readyAtOnce(string $job): bool
    {
        [$service, $inner] = $this->split($job);

        return $service instanceof ReadyAtOnce && $service->readyAtOnce($inner);
    }

    /** @return array{0: Transcriber, 1: string} */
    private function split(string $job): array
    {
        $key = strstr($job, ':', true);
        if ($key === false || ! isset($this->services[$key])) {
            throw new TranscribeFailed('That voice note couldn’t be found. Try again, or type it.');
        }

        return [$this->services[$key], substr($job, strlen($key) + 1)];
    }
}
