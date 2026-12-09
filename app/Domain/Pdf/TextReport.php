<?php

namespace App\Domain\Pdf;

use App\Domain\Marketing\Templates\PdfDocument;
use Illuminate\Support\Carbon;

/**
 * A plain A4 report written line by line, starting new pages as needed: disclosure records, sale
 * advice, signing certificates and sale records.
 */
final class TextReport
{
    public const W = 595.28;

    public const H = 841.89;

    public const M = 48;

    private PdfDocument $pdf;

    private float $y = 0;

    public function __construct(string $title)
    {
        $this->pdf = new PdfDocument($title);
        $this->page();
    }

    public function title(string $text): self
    {
        return $this->line($text, 18, true);
    }

    public function heading(string $text): self
    {
        $this->y += 6;

        return $this->line($text, 12, true);
    }

    public function line(string $text, float $size = 10, bool $bold = false, float $indent = 0): self
    {
        foreach ($this->pdf->wrap($text, self::W - 2 * self::M - $indent, $size, $bold) as $wrapped) {
            if ($this->y + $size * 1.5 > self::H - self::M) {
                $this->page();
            }
            $this->pdf->text(self::M + $indent, $this->y, $wrapped, $size, $bold, '#10241F', maxWidth: self::W - 2 * self::M - $indent);
            $this->y += $size * 1.45;
        }

        return $this;
    }

    /** A label and its value on one line. */
    public function field(string $label, ?string $value): self
    {
        return $value === null || $value === '' ? $this : $this->line("{$label}: {$value}", 10);
    }

    public function gap(float $points = 8): self
    {
        $this->y += $points;

        return $this;
    }

    public function output(): string
    {
        return $this->pdf->output();
    }

    public static function when(?Carbon $at): string
    {
        return $at === null ? '' : $at->copy()->setTimezone('Australia/Sydney')->format('j M Y, g:ia');
    }

    private function page(): void
    {
        $this->pdf->addPage(self::W, self::H);
        $this->y = self::M;
    }
}
