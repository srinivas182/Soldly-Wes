<?php

namespace App\Domain\Vault;

/** No scanner configured: the version is stored as unscanned, and the vault says so. */
class NullScanner implements DocumentScanner
{
    public function scan(string $bytes): string
    {
        return 'unscanned';
    }
}
