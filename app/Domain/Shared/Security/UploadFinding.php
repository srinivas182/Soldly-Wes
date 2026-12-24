<?php

namespace App\Domain\Shared\Security;

/** Why an upload was blocked: a short kind for the audit log and a plain detail for HQ. */
final class UploadFinding
{
    public function __construct(public readonly string $kind, public readonly string $detail) {}
}
