<?php

namespace App\Domain\Pdf;

use RuntimeException;

/** A PDF SoldSolo cannot read or change safely (damaged, encrypted or unusual). */
class PdfException extends RuntimeException {}
