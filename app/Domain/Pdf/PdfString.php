<?php

namespace App\Domain\Pdf;

/** A string, as raw bytes. Written back as hex when it was hex, or when it holds odd bytes. */
final class PdfString
{
    public function __construct(public readonly string $bytes, public readonly bool $hex = false) {}
}
