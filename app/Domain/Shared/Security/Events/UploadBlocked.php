<?php

namespace App\Domain\Shared\Security\Events;

/** An upload was refused by the upload scanner (Sprint 62.1). Security alerts listen for it. */
final class UploadBlocked
{
    /** @param  array<string, mixed>  $details */
    public function __construct(public readonly array $details) {}
}
