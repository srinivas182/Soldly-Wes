<?php

namespace App\Domain\Pdf;

/** PDF syntax written exactly as given (placeholders filled in after the file is laid out). */
final class PdfRaw
{
    public function __construct(public readonly string $syntax) {}
}
