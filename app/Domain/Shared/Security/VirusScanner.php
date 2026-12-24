<?php

namespace App\Domain\Shared\Security;

/** Scans a stored upload for viruses (Sprint 62.1). */
interface VirusScanner
{
    /** Whether a scanner is switched on (CLAMD_SOCKET is set). */
    public function enabled(): bool;

    public function scan(string $path): VirusVerdict;
}
