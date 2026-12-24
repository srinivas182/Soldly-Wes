<?php

namespace App\Domain\Shared\Security;

/** Used when CLAMD_SOCKET is not set: the built-in upload checks still run. */
final class NoVirusScanner implements VirusScanner
{
    public function enabled(): bool
    {
        return false;
    }

    public function scan(string $path): VirusVerdict
    {
        return VirusVerdict::clean();
    }
}
