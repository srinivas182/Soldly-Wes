<?php

namespace App\Domain\Billing\Invoices;

/**
 * A very small PDF writer for text documents (A4, Helvetica). Enough for invoices without
 * adding a dependency. Text is converted to Windows-1252, which covers the characters used.
 */
class SimplePdf
{
    /** @var list<string> */
    private array $ops = [];

    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false): self
    {
        $font = $bold ? 'F2' : 'F1';
        $this->ops[] = sprintf('BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET', $font, $size, $x, 842 - $y, $this->escape($text));

        return $this;
    }

    /** Right-aligned text ending at $x (approximate Helvetica width). */
    public function textRight(float $x, float $y, string $text, float $size = 10, bool $bold = false): self
    {
        return $this->text($x - $this->width($text, $size), $y, $text, $size, $bold);
    }

    public function line(float $x1, float $y1, float $x2, float $y2): self
    {
        $this->ops[] = sprintf('%.2F %.2F m %.2F %.2F l S', $x1, 842 - $y1, $x2, 842 - $y2);

        return $this;
    }

    public function output(): string
    {
        $content = "0.6 w\n".implode("\n", $this->ops);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    private function escape(string $text): string
    {
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $encoded === false ? $text : $encoded);
    }

    private function width(string $text, float $size): float
    {
        return strlen($text) * $size * 0.5;
    }
}
