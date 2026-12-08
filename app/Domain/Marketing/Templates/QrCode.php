<?php

namespace App\Domain\Marketing\Templates;

use InvalidArgumentException;

/**
 * QR code encoder (byte mode, error correction level M): a line-for-line port of
 * resources/js/lib/qr.ts, so print pieces and the browser make the same codes. Follows
 * ISO/IEC 18004 as laid out in Project Nayuki's reference generator (MIT licence).
 */
class QrCode
{
    private const ECC_PER_BLOCK_M = [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28];

    private const BLOCKS_M = [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23];

    private const MAX_VERSION = 26;

    /** @var array<int, array<int, bool>> */
    private array $modules = [];

    /** @var array<int, array<int, bool>> */
    private array $fixed = [];

    private int $size = 0;

    /**
     * The module grid, rows of dark (true) and light (false), without the quiet zone.
     *
     * @return array<int, array<int, bool>>
     */
    public function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);

        $ver = 1;
        for (; $ver <= self::MAX_VERSION; $ver++) {
            $ccBits = $ver <= 9 ? 8 : 16;
            if (4 + $ccBits + count($bytes) * 8 <= self::dataCodewords($ver) * 8) {
                break;
            }
        }
        if ($ver > self::MAX_VERSION) {
            throw new InvalidArgumentException('Text too long for a QR code');
        }

        // Data bits: byte mode, length, bytes, terminator, padding.
        $bits = [];
        $push = function (int $value, int $len) use (&$bits): void {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $push(0b0100, 4);
        $push(count($bytes), $ver <= 9 ? 8 : 16);
        foreach ($bytes as $b) {
            $push($b, 8);
        }
        $capacity = self::dataCodewords($ver) * 8;
        $push(0, min(4, $capacity - count($bits)));
        $push(0, (8 - (count($bits) % 8)) % 8);
        for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $push($pad, 8);
        }
        $data = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $data[] = (int) bindec(implode('', array_slice($bits, $i, 8)));
        }

        // Error correction, split into blocks and interleaved.
        $numBlocks = self::BLOCKS_M[$ver];
        $eccLen = self::ECC_PER_BLOCK_M[$ver];
        $rawCodewords = intdiv(self::rawDataModules($ver), 8);
        $numShort = $numBlocks - ($rawCodewords % $numBlocks);
        $shortLen = intdiv($rawCodewords, $numBlocks);
        $divisor = self::rsDivisor($eccLen);
        $blocks = [];
        for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
            $dat = array_slice($data, $k, $shortLen - $eccLen + ($i < $numShort ? 0 : 1));
            $k += count($dat);
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $codewords = [];
        for ($i = 0; $i < count($blocks[0]); $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $codewords[] = $block[$i];
                }
            }
        }

        $size = $this->size = $ver * 4 + 17;
        $this->modules = array_fill(0, $size, array_fill(0, $size, false));
        $this->fixed = array_fill(0, $size, array_fill(0, $size, false));

        // Timing, finder and alignment patterns.
        for ($i = 0; $i < $size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    $dist = max(abs($dx), abs($dy));
                    if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                        $this->set($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        if ($ver > 1) {
            $numAlign = intdiv($ver, 7) + 2;
            $step = (int) ceil(($ver * 4 + 4) / ($numAlign * 2 - 2)) * 2;
            $pos = [6];
            for ($p = $size - 7; count($pos) < $numAlign; $p -= $step) {
                array_splice($pos, 1, 0, [$p]);
            }
            $last = count($pos) - 1;
            foreach ($pos as $i => $y) {
                foreach ($pos as $j => $x) {
                    if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                        continue;
                    }
                    for ($dy = -2; $dy <= 2; $dy++) {
                        for ($dx = -2; $dx <= 2; $dx++) {
                            $this->set($x + $dx, $y + $dy, max(abs($dx), abs($dy)) !== 1);
                        }
                    }
                }
            }
        }

        $this->drawFormat(0);

        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $v = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $a = $size - 11 + ($i % 3);
                $b = intdiv($i, 3);
                $this->set($a, $b, self::bit($v, $i));
                $this->set($b, $a, self::bit($v, $i));
            }
        }

        // Data, in the zigzag order.
        $i = 0;
        $total = count($codewords) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $size - 1 - $vert : $vert;
                    if (! $this->fixed[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = self::bit($codewords[$i >> 3], 7 - ($i & 7));
                        $i++;
                    }
                }
            }
        }

        $best = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->drawFormat($m);
            $p = self::penalty($this->modules);
            if ($p < $bestPenalty) {
                $best = $m;
                $bestPenalty = $p;
            }
            $this->applyMask($m);
        }
        $this->applyMask($best);
        $this->drawFormat($best);

        return $this->modules;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->fixed[$y][$x] = true;
    }

    private function drawFormat(int $mask): void
    {
        $size = $this->size;
        $data = (0 << 3) | $mask; // level M
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $f = (($data << 10) | $rem) ^ 0x5412;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, self::bit($f, $i));
        }
        $this->set(8, 7, self::bit($f, 6));
        $this->set(8, 8, self::bit($f, 7));
        $this->set(7, 8, self::bit($f, 8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, self::bit($f, $i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($size - 1 - $i, 8, self::bit($f, $i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $size - 15 + $i, self::bit($f, $i));
        }
        $this->set(8, $size - 8, true);
    }

    private function applyMask(int $m): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($m) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => (($x * $y) % 2) + (($x * $y) % 3) === 0,
                    6 => ((($x * $y) % 2) + (($x * $y) % 3)) % 2 === 0,
                    default => ((($x + $y) % 2) + (($x * $y) % 3)) % 2 === 0,
                };
                if (! $this->fixed[$y][$x] && $invert) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    private static function rawDataModules(int $ver): int
    {
        $result = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $numAlign = intdiv($ver, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($ver >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function dataCodewords(int $ver): int
    {
        return intdiv(self::rawDataModules($ver), 8) - self::ECC_PER_BLOCK_M[$ver] * self::BLOCKS_M[$ver];
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z & 0xFF;
    }

    /**
     * @return array<int, int>
     */
    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $data
     * @param  array<int, int>  $divisor
     * @return array<int, int>
     */
    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ (int) array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMul($coef, $factor);
            }
        }

        return $result;
    }

    private static function bit(int $x, int $i): bool
    {
        return (($x >> $i) & 1) !== 0;
    }

    /**
     * Rules 1, 2, 3 and 4 of the standard's mask penalty.
     *
     * @param  array<int, array<int, bool>>  $m
     */
    private static function penalty(array $m): int
    {
        $size = count($m);
        $result = 0;
        foreach ([false, true] as $transpose) {
            for ($a = 0; $a < $size; $a++) {
                $run = 1;
                $row = '';
                for ($b = 0; $b < $size; $b++) {
                    $cell = $transpose ? $m[$b][$a] : $m[$a][$b];
                    $row .= $cell ? '1' : '0';
                    if ($b > 0 && $cell === ($transpose ? $m[$b - 1][$a] : $m[$a][$b - 1])) {
                        $run++;
                    } else {
                        if ($run >= 5) {
                            $result += $run - 2;
                        }
                        $run = 1;
                    }
                }
                if ($run >= 5) {
                    $result += $run - 2;
                }
                foreach (['10111010000', '00001011101'] as $pattern) {
                    for ($at = strpos($row, $pattern); $at !== false; $at = strpos($row, $pattern, $at + 1)) {
                        $result += 40;
                    }
                }
            }
        }
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($m[$y][$x]) {
                    $dark++;
                }
                if ($y > 0 && $x > 0 && $m[$y][$x] === $m[$y - 1][$x] && $m[$y][$x] === $m[$y][$x - 1] && $m[$y][$x] === $m[$y - 1][$x - 1]) {
                    $result += 3;
                }
            }
        }

        return $result + intdiv(abs($dark * 20 - $size * $size * 10), $size * $size) * 10;
    }
}
