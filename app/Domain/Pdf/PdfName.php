<?php

namespace App\Domain\Pdf;

/** A name: "/Type". Stored without the slash, with #xx escapes decoded. */
final class PdfName
{
    public function __construct(public readonly string $name) {}
}
