<?php

namespace App\Domain\Shared\Security;

/** The answer from the virus scanner: clean, infected (with the signature name) or unavailable. */
final class VirusVerdict
{
    private function __construct(public readonly string $status, public readonly ?string $detail = null) {}

    public static function clean(): self
    {
        return new self('clean');
    }

    public static function infected(string $signature): self
    {
        return new self('infected', $signature);
    }

    public static function unavailable(string $reason): self
    {
        return new self('unavailable', $reason);
    }

    public function isClean(): bool
    {
        return $this->status === 'clean';
    }

    public function isInfected(): bool
    {
        return $this->status === 'infected';
    }
}
