<?php

namespace App\Domain\Marketing\Templates;

use App\Support\Brand;
use InvalidArgumentException;

/**
 * A small PDF writer for print pieces (brochures and signboard artwork), written in-house
 * because packages cannot be added to this project. It does what those pieces need and no more:
 * pages of any size, filled rectangles, text in Helvetica and Helvetica Bold (the PDF standard
 * fonts, so nothing is embedded) or in a brand's own TrueType fonts (embedded), word wrapping, JPEG photos cropped to fill a box, vector QR
 * codes and links. Coordinates are in points from the top-left corner of the page.
 */
class PdfDocument
{
    private const WIDTHS = [
        'Helvetica' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 278, 556, 0, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 0, 611, 0, 0, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 0, 500, 667, 278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 278, 278, 333, 556, 537, 278, 333, 278, 365, 556, 834, 834, 834, 611, 667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611, 556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278, 556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500],
        'Helvetica-Bold' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 278, 556, 0, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 0, 611, 0, 0, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 0, 500, 667, 278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 278, 278, 333, 611, 556, 278, 333, 278, 365, 556, 834, 834, 834, 611, 722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611, 556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278, 611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556],
    ];

    /** @var list<array{width: float, height: float, ops: list<string>, links: list<array{0: float, 1: float, 2: float, 3: float, 4: string}>, bleed: float}> */
    private array $pages = [];

    /** @var list<array{data: string, width: int, height: int, channels: int}> */
    private array $images = [];

    /** @var array<string, int> */
    private array $imageIndex = [];

    /** @var array{0: TrueTypeFont|null, 1: TrueTypeFont|null} regular and bold; null is Helvetica */
    private array $fonts = [null, null];

    public function __construct(private readonly string $title = 'SoldSolo') {}

    /** Use a brand's fonts (embedded) instead of Helvetica. Null keeps Helvetica for that weight. */
    public function useFonts(?TrueTypeFont $regular, ?TrueTypeFont $bold): self
    {
        $this->fonts = [$regular, $bold ?? $regular];

        return $this;
    }

    public static function mm(float $millimetres): float
    {
        return $millimetres * 72 / 25.4;
    }

    /**
     * A page. With $bleed (points), the page includes the bleed on every side and records the
     * TrimBox and BleedBox printers use.
     */
    public function addPage(float $width, float $height, float $bleed = 0): self
    {
        $this->pages[] = ['width' => $width, 'height' => $height, 'ops' => [], 'links' => [], 'bleed' => $bleed];

        return $this;
    }

    /** A straight line. */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width, string $hex): self
    {
        [$r, $g, $b] = self::rgb($hex);
        $this->op(sprintf('%s w %s %s %s RG %s %s m %s %s l S', self::n($width), $r, $g, $b, self::n($x1), self::n($this->flip($y1)), self::n($x2), self::n($this->flip($y2))));

        return $this;
    }

    /**
     * Crop marks at the four corners of the trim, drawn in the bleed area, for print-ready
     * artwork. $bleed is the distance from the page edge to the trim.
     */
    public function cropMarks(float $bleed): self
    {
        $page = $this->pages[count($this->pages) - 1];
        [$w, $h] = [$page['width'], $page['height']];
        $len = max(4.0, $bleed - 2);
        foreach ([[$bleed, $bleed], [$w - $bleed, $bleed], [$bleed, $h - $bleed], [$w - $bleed, $h - $bleed]] as [$x, $y]) {
            $outX = $x < $w / 2 ? -1 : 1;
            $outY = $y < $h / 2 ? -1 : 1;
            // Registration black, kept clear of the trim by 1 pt.
            $this->line($x + $outX, $y, $x + $outX * $len, $y, 0.25, '#000000');
            $this->line($x, $y + $outY, $x, $y + $outY * $len, 0.25, '#000000');
        }

        return $this;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public function rect(float $x, float $y, float $w, float $h, string $hex): self
    {
        [$r, $g, $b] = self::rgb($hex);
        $this->op(sprintf('%s %s %s rg %s %s %s %s re f', $r, $g, $b, self::n($x), self::n($this->flip($y + $h)), self::n($w), self::n($h)));

        return $this;
    }

    /** Width of a line of text in points. */
    public function width(string $text, float $size, bool $bold = false): float
    {
        $font = $this->fonts[$bold ? 1 : 0];
        $table = self::WIDTHS[$bold ? 'Helvetica-Bold' : 'Helvetica'];
        $total = 0;
        foreach (str_split(self::encode($text)) as $char) {
            $code = ord($char);
            if ($code >= 32) {
                $total += $font !== null ? ($font->widths[$code] ?? 0) : $table[$code - 32];
            }
        }

        return $total * $size / 1000;
    }

    /** The largest size, up to $size, at which the text fits the width on one line. */
    public function fit(string $text, float $maxWidth, float $size, bool $bold = false): float
    {
        $width = $this->width($text, $size, $bold);

        return $width > $maxWidth ? $size * $maxWidth / $width : $size;
    }

    /**
     * One line of text. $y is the top of the line. Text longer than $maxWidth is shortened with
     * an ellipsis.
     */
    public function text(float $x, float $y, string $text, float $size, bool $bold = false, string $hex = '#000000', string $align = 'left', ?float $maxWidth = null): self
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($maxWidth !== null && $this->width($text, $size, $bold) > $maxWidth) {
            while ($text !== '' && $this->width($text.'…', $size, $bold) > $maxWidth) {
                $text = mb_substr($text, 0, -1);
            }
            $text = rtrim($text).'…';
        }
        $width = $this->width($text, $size, $bold);
        $left = match ($align) {
            'center' => $x - $width / 2,
            'right' => $x - $width,
            default => $x,
        };
        [$r, $g, $b] = self::rgb($hex);
        $this->op(sprintf('BT /%s %s Tf %s %s %s rg %s %s Td (%s) Tj ET', $bold ? 'F2' : 'F1', self::n($size), $r, $g, $b, self::n($left), self::n($this->flip($y + $size * 0.78)), self::escape(self::encode($text))));

        return $this;
    }

    /**
     * Split text into lines that fit a width. Blank lines separate paragraphs (kept as "").
     *
     * @return list<string>
     */
    public function wrap(string $text, float $width, float $size, bool $bold = false): array
    {
        $lines = [];
        $paragraphs = preg_split('/\n\s*\n/', trim(str_replace("\r", '', $text))) ?: [];
        foreach ($paragraphs as $p => $paragraph) {
            if ($p > 0) {
                $lines[] = '';
            }
            $line = '';
            foreach (preg_split('/\s+/u', trim($paragraph)) ?: [] as $word) {
                $candidate = $line === '' ? $word : "{$line} {$word}";
                if ($line !== '' && $this->width($candidate, $size, $bold) > $width) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * A JPEG scaled to fill the box and cropped to it (like CSS object-fit: cover).
     */
    public function image(string $jpeg, float $x, float $y, float $w, float $h): self
    {
        $key = md5($jpeg);
        if (! isset($this->imageIndex[$key])) {
            $info = @getimagesizefromstring($jpeg);
            if ($info === false || $info[2] !== IMAGETYPE_JPEG) {
                throw new InvalidArgumentException('Only JPEG images can be placed in a PDF.');
            }
            $this->images[] = ['data' => $jpeg, 'width' => (int) $info[0], 'height' => (int) $info[1], 'channels' => (int) ($info['channels'] ?? 3)];
            $this->imageIndex[$key] = count($this->images) - 1;
        }
        $index = $this->imageIndex[$key];
        $img = $this->images[$index];
        $scale = max($w / $img['width'], $h / $img['height']);
        $dw = $img['width'] * $scale;
        $dh = $img['height'] * $scale;
        $dx = $x - ($dw - $w) / 2;
        $dy = $y - ($dh - $h) / 2;
        $this->op(sprintf('q %s %s %s %s re W n %s 0 0 %s %s %s cm /Im%d Do Q',
            self::n($x), self::n($this->flip($y + $h)), self::n($w), self::n($h),
            self::n($dw), self::n($dh), self::n($dx), self::n($this->flip($dy + $dh)), $index));

        return $this;
    }

    /**
     * A QR code drawn as vector squares on a white square with a quiet zone.
     *
     * @param  array<int, array<int, bool>>  $matrix
     */
    public function qr(array $matrix, float $x, float $y, float $size): self
    {
        $count = count($matrix) + 8;
        $module = $size / $count;
        $this->rect($x, $y, $size, $size, '#FFFFFF');
        $ops = ['0 0 0 rg'];
        foreach ($matrix as $row => $cells) {
            foreach ($cells as $col => $dark) {
                if ($dark) {
                    $ops[] = sprintf('%s %s %s %s re', self::n($x + ($col + 4) * $module), self::n($this->flip($y + ($row + 5) * $module)), self::n($module + 0.01), self::n($module + 0.01));
                }
            }
        }
        $ops[] = 'f';
        $this->op(implode("\n", $ops));

        return $this;
    }

    public function link(float $x, float $y, float $w, float $h, string $url): self
    {
        $this->pages[count($this->pages) - 1]['links'][] = [$x, $y, $w, $h, $url];

        return $this;
    }

    public function output(): string
    {
        if ($this->pages === []) {
            throw new InvalidArgumentException('A PDF needs at least one page.');
        }

        // Objects: 1 catalog, 2 pages, 3-4 fonts, 5 info, then images, then each page with its content and links.
        $objects = [];
        $objects[5] = '<< /Title ('.self::escape(self::encode($this->title)).') /Producer ('.Brand::name().') /CreationDate (D:'.gmdate('YmdHis').'Z) >>';
        $next = 6;
        $embedded = [];
        foreach ([3 => ['Helvetica', $this->fonts[0]], 4 => ['Helvetica-Bold', $this->fonts[1]]] as $id => [$standard, $font]) {
            if ($font === null) {
                $objects[$id] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$standard} /Encoding /WinAnsiEncoding >>";

                continue;
            }
            $key = spl_object_id($font);
            if (! isset($embedded[$key])) {
                $file = $next++;
                $descriptor = $next++;
                $stream = (string) gzcompress($font->data);
                $objects[$file] = '<< /Length '.strlen($stream).' /Length1 '.strlen($font->data)." /Filter /FlateDecode >>\nstream\n{$stream}\nendstream";
                $objects[$descriptor] = sprintf('<< /Type /FontDescriptor /FontName /%s /Flags %d /FontBBox [%s] /ItalicAngle 0 /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R >>',
                    $font->name, $font->serif ? 34 : 32, implode(' ', $font->bbox), $font->ascent, $font->descent, $font->capHeight, $file);
                $embedded[$key] = $descriptor;
            }
            $objects[$id] = sprintf('<< /Type /Font /Subtype /TrueType /BaseFont /%s /FirstChar 32 /LastChar 255 /Widths [%s] /Encoding /WinAnsiEncoding /FontDescriptor %d 0 R >>',
                $font->name, implode(' ', $font->widths), $embedded[$key]);
        }
        $xobjects = [];
        foreach ($this->images as $i => $img) {
            $colour = $img['channels'] === 1 ? '/DeviceGray' : ($img['channels'] === 4 ? '/DeviceCMYK' : '/DeviceRGB');
            $decode = $img['channels'] === 4 ? ' /Decode [1 0 1 0 1 0 1 0]' : '';
            $objects[$next] = "<< /Type /XObject /Subtype /Image /Width {$img['width']} /Height {$img['height']} /ColorSpace {$colour} /BitsPerComponent 8{$decode} /Filter /DCTDecode /Length ".strlen($img['data'])." >>\nstream\n{$img['data']}\nendstream";
            $xobjects[] = "/Im{$i} {$next} 0 R";
            $next++;
        }
        $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >> /XObject << '.implode(' ', $xobjects).' >> /ProcSet [/PDF /Text /ImageC] >>';

        $kids = [];
        foreach ($this->pages as $page) {
            $pageId = $next++;
            $contentId = $next++;
            $annots = [];
            foreach ($page['links'] as [$x, $y, $w, $h, $url]) {
                $annotId = $next++;
                $objects[$annotId] = sprintf('<< /Type /Annot /Subtype /Link /Rect [%s %s %s %s] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>',
                    self::n($x), self::n($page['height'] - $y - $h), self::n($x + $w), self::n($page['height'] - $y), self::escape($url));
                $annots[] = "{$annotId} 0 R";
            }
            $stream = (string) gzcompress(implode("\n", $page['ops']));
            $objects[$contentId] = '<< /Length '.strlen($stream)." /Filter /FlateDecode >>\nstream\n{$stream}\nendstream";
            $boxes = $page['bleed'] > 0 ? sprintf(' /BleedBox [0 0 %s %s] /TrimBox [%s %s %s %s]', self::n($page['width']), self::n($page['height']),
                self::n($page['bleed']), self::n($page['bleed']), self::n($page['width'] - $page['bleed']), self::n($page['height'] - $page['bleed'])) : '';
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s]%s /Resources %s /Contents %d 0 R%s >>',
                self::n($page['width']), self::n($page['height']), $boxes, $resources, $contentId, $annots !== [] ? ' /Annots ['.implode(' ', $annots).']' : '');
            $kids[] = "{$pageId} 0 R";
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= isset($offsets[$id]) ? sprintf("%010d 00000 n \n", $offsets[$id]) : "0000000000 65535 f \n";
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function op(string $op): void
    {
        if ($this->pages === []) {
            throw new InvalidArgumentException('Add a page first.');
        }
        $this->pages[count($this->pages) - 1]['ops'][] = $op;
    }

    private function flip(float $y): float
    {
        return $this->pages[count($this->pages) - 1]['height'] - $y;
    }

    private static function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            $hex = '000000';
        }

        return [
            self::n(hexdec(substr($hex, 0, 2)) / 255),
            self::n(hexdec(substr($hex, 2, 2)) / 255),
            self::n(hexdec(substr($hex, 4, 2)) / 255),
        ];
    }

    /** UTF-8 to the Windows-1252 encoding the standard fonts use. */
    private static function encode(string $text): string
    {
        $text = strtr($text, ['²' => '2', '−' => '-', '→' => '->']);
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
