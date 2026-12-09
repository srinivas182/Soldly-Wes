<?php

namespace App\Domain\Marketing\Templates;

use InvalidArgumentException;

/**
 * Reads what a PDF needs from a TrueType font file (glyph outlines in a "glyf" table): the
 * metrics for the font descriptor and the width of each Windows-1252 character, so the font can
 * be embedded whole (FontFile2) with WinAnsiEncoding. Written in-house because packages cannot be
 * added to this project; the brand fonts are already subset to Latin, so embedding them whole
 * keeps PDFs small.
 */
class TrueTypeFont
{
    public readonly string $name;

    /** @var array<int, int> widths in thousandths of an em, for codes 32 to 255 */
    public readonly array $widths;

    /** @var array{0: int, 1: int, 2: int, 3: int} */
    public readonly array $bbox;

    public readonly int $ascent;

    public readonly int $descent;

    public readonly int $capHeight;

    public readonly bool $serif;

    /**
     * @param  array<int, int>  $widths
     * @param  array{0: int, 1: int, 2: int, 3: int}  $bbox
     */
    private function __construct(public readonly string $data, string $name, array $widths, array $bbox, int $ascent, int $descent, int $capHeight, bool $serif)
    {
        $this->name = $name;
        $this->widths = $widths;
        $this->bbox = $bbox;
        $this->ascent = $ascent;
        $this->descent = $descent;
        $this->capHeight = $capHeight;
        $this->serif = $serif;
    }

    /** @var array<string, self> */
    private static array $cache = [];

    public static function load(string $path): self
    {
        if (isset(self::$cache[$path])) {
            return self::$cache[$path];
        }
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new InvalidArgumentException("Font not found: {$path}");
        }

        return self::$cache[$path] = self::parse($data);
    }

    public static function parse(string $data): self
    {
        if (strlen($data) < 12 || ! in_array(substr($data, 0, 4), ["\x00\x01\x00\x00", 'true'], true)) {
            throw new InvalidArgumentException('Only TrueType fonts with glyph outlines can be embedded.');
        }
        $tables = [];
        $count = self::u16($data, 4);
        for ($i = 0; $i < $count; $i++) {
            $at = 12 + $i * 16;
            $tables[substr($data, $at, 4)] = [self::u32($data, $at + 8), self::u32($data, $at + 12)];
        }
        foreach (['head', 'hhea', 'hmtx', 'cmap', 'name', 'glyf'] as $required) {
            if (! isset($tables[$required])) {
                throw new InvalidArgumentException("The font has no {$required} table.");
            }
        }

        $head = $tables['head'][0];
        $unitsPerEm = self::u16($data, $head + 18);
        $scale = 1000 / max(1, $unitsPerEm);
        $bbox = [
            (int) round(self::s16($data, $head + 36) * $scale), (int) round(self::s16($data, $head + 38) * $scale),
            (int) round(self::s16($data, $head + 40) * $scale), (int) round(self::s16($data, $head + 42) * $scale),
        ];

        $hhea = $tables['hhea'][0];
        $ascent = (int) round(self::s16($data, $hhea + 4) * $scale);
        $descent = (int) round(self::s16($data, $hhea + 6) * $scale);
        $metrics = self::u16($data, $hhea + 34);

        $capHeight = $ascent;
        $serif = false;
        if (isset($tables['OS/2'])) {
            $os2 = $tables['OS/2'][0];
            if (self::u16($data, $os2) >= 2 && $tables['OS/2'][1] >= 90) {
                $capHeight = (int) round(self::s16($data, $os2 + 88) * $scale);
            }
            // PANOSE serif style: 11 to 13 are sans serif.
            $family = ord($data[$os2 + 32]);
            $style = ord($data[$os2 + 33]);
            $serif = $family === 2 && $style > 1 && ($style < 11 || $style > 13);
        }

        $hmtx = $tables['hmtx'][0];
        $advance = function (int $glyph) use ($data, $hmtx, $metrics): int {
            $index = min($glyph, $metrics - 1);

            return self::u16($data, $hmtx + $index * 4);
        };

        $map = self::cmap($data, $tables['cmap'][0]);
        $widths = [];
        for ($code = 32; $code <= 255; $code++) {
            $char = @iconv('Windows-1252', 'UTF-32BE', chr($code));
            $unpacked = $char !== false && strlen($char) === 4 ? unpack('N', $char) : false;
            $unicode = $unpacked !== false ? (int) $unpacked[1] : 0;
            $glyph = $map[$unicode] ?? 0;
            $widths[$code] = (int) round($advance($glyph) * $scale);
        }

        return new self($data, self::postScriptName($data, $tables['name'][0]), $widths, $bbox, $ascent, $descent, $capHeight, $serif);
    }

    /**
     * Unicode to glyph index, from the format 4 subtable (Windows, Unicode BMP).
     *
     * @return array<int, int>
     */
    private static function cmap(string $data, int $cmap): array
    {
        $count = self::u16($data, $cmap + 2);
        $offset = null;
        for ($i = 0; $i < $count; $i++) {
            $platform = self::u16($data, $cmap + 4 + $i * 8);
            $encoding = self::u16($data, $cmap + 6 + $i * 8);
            $at = $cmap + self::u32($data, $cmap + 8 + $i * 8);
            if (self::u16($data, $at) === 4 && (($platform === 3 && $encoding === 1) || $platform === 0)) {
                $offset = $at;
                break;
            }
        }
        if ($offset === null) {
            throw new InvalidArgumentException('The font has no Unicode character map.');
        }

        $segments = self::u16($data, $offset + 6) / 2;
        $ends = $offset + 14;
        $starts = $ends + $segments * 2 + 2;
        $deltas = $starts + $segments * 2;
        $ranges = $deltas + $segments * 2;
        $map = [];
        for ($s = 0; $s < $segments; $s++) {
            $end = self::u16($data, $ends + $s * 2);
            $start = self::u16($data, $starts + $s * 2);
            $delta = self::s16($data, $deltas + $s * 2);
            $range = self::u16($data, $ranges + $s * 2);
            for ($c = $start; $c <= min($end, 0x2122); $c++) {
                if ($range === 0) {
                    $glyph = ($c + $delta) & 0xFFFF;
                } else {
                    $at = $ranges + $s * 2 + $range + ($c - $start) * 2;
                    $glyph = self::u16($data, $at);
                    if ($glyph !== 0) {
                        $glyph = ($glyph + $delta) & 0xFFFF;
                    }
                }
                $map[$c] = $glyph;
            }
        }

        return $map;
    }

    private static function postScriptName(string $data, int $name): string
    {
        $count = self::u16($data, $name + 2);
        $strings = $name + self::u16($data, $name + 4);
        for ($i = 0; $i < $count; $i++) {
            $at = $name + 6 + $i * 12;
            if (self::u16($data, $at + 6) !== 6) {
                continue;
            }
            $raw = substr($data, $strings + self::u16($data, $at + 10), self::u16($data, $at + 8));
            $text = self::u16($data, $at) === 1 ? $raw : (string) @iconv('UTF-16BE', 'UTF-8', $raw);
            $clean = (string) preg_replace('/[^A-Za-z0-9\-]/', '', $text);
            if ($clean !== '') {
                return $clean;
            }
        }

        return 'BrandFont';
    }

    private static function u16(string $data, int $at): int
    {
        $v = unpack('n', $data, $at);

        return $v !== false ? (int) $v[1] : 0;
    }

    private static function s16(string $data, int $at): int
    {
        $v = self::u16($data, $at);

        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    private static function u32(string $data, int $at): int
    {
        $v = unpack('N', $data, $at);

        return $v !== false ? (int) $v[1] : 0;
    }
}
