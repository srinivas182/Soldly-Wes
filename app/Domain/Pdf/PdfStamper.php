<?php

namespace App\Domain\Pdf;

/**
 * Stamps a line of text along the bottom of every page ("Copy for Bea Buyer, given 9 Dec 2026
 * through SoldSolo"), as an incremental update. The original document is untouched underneath:
 * its bytes are the first bytes of the stamped copy, so its fingerprint can still be checked.
 */
final class PdfStamper
{
    /**
     * @throws PdfException when the PDF can't be read or changed (damaged or password protected)
     */
    public function stamp(string $pdf, string $text, string $align = 'center'): string
    {
        $reader = new PdfReader($pdf);
        $update = new PdfUpdate($reader);
        $pages = $reader->pages();
        if ($pages === []) {
            throw new PdfException('No pages');
        }

        $font = $update->add(new PdfDict([
            'Type' => new PdfName('Font'), 'Subtype' => new PdfName('Type1'),
            'BaseFont' => new PdfName('Helvetica'), 'Encoding' => new PdfName('WinAnsiEncoding'),
        ]));
        $save = $update->addStream("q\n", null, false);
        $line = self::winAnsi($text);

        foreach ($pages as [$num, $page]) {
            $box = $reader->inherited($page, 'CropBox') ?? $reader->inherited($page, 'MediaBox') ?? [0, 0, 595, 842];
            $box = array_map(fn ($v) => (float) $reader->resolve($v), is_array($box) ? $box : [0, 0, 595, 842]);
            [$x0, $y0, $x1] = [min($box[0], $box[2]), min($box[1], $box[3]), max($box[0], $box[2])];
            $size = 7.0;
            $width = strlen($line) * $size * 0.5;
            $x = $align === 'right' ? max($x0 + 12, $x1 - $width - 24) : max($x0 + 12, ($x0 + $x1 - $width) / 2);
            $y = $align === 'right' ? $y0 + 20 : $y0 + 8;
            $draw = sprintf("Q\nq 0.35 g BT /SoldlyStamp %.1F Tf %.2F %.2F Td (%s) Tj ET Q\n", $size, $x, $y, strtr($line, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']));
            $after = $update->addStream($draw);

            $contents = $reader->resolve($page->get('Contents'));
            $existing = match (true) {
                is_array($contents) => $contents,
                $page->get('Contents') instanceof PdfRef => [$page->get('Contents')],
                default => [],
            };

            $resources = $reader->resolve($reader->inherited($page, 'Resources'));
            $resources = $resources instanceof PdfDict ? new PdfDict($resources->items) : new PdfDict;
            $fonts = $reader->resolve($resources->get('Font'));
            $fonts = $fonts instanceof PdfDict ? new PdfDict($fonts->items) : new PdfDict;
            $fonts->set('SoldlyStamp', $font);
            $resources->set('Font', $fonts);

            $copy = new PdfDict($page->items);
            $copy->set('Contents', [$save, ...$existing, $after]);
            $copy->set('Resources', $resources);
            $update->set($num, $copy);
        }

        return $update->output();
    }

    public static function winAnsi(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }
}
