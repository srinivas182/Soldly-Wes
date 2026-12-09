<?php

namespace App\Domain\Vault;

/**
 * Malware scanning for uploaded documents. Returns 'clean', or 'unscanned' when no scanner is
 * configured (local development and tests). Throws when a file is infected.
 */
interface DocumentScanner
{
    /**
     * @throws InfectedFile
     */
    public function scan(string $bytes): string;
}
