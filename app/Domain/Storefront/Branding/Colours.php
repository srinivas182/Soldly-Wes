<?php

namespace App\Domain\Storefront\Branding;

/**
 * Colour maths for brand colours (WCAG 2.2 definitions), shared by storefronts and the
 * marketing pieces. Mirrors resources/js/lib/brand.ts.
 */
class Colours
{
    public const INK = '#10241F';

    public static function luminance(string $hex): float
    {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            return 0.0;
        }
        $channels = array_map(function (string $pair): float {
            $v = hexdec($pair) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function contrast(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    /** White text on the colour when it reaches 4.5:1, otherwise near-black. */
    public static function textOn(string $background): string
    {
        return self::contrast($background, '#FFFFFF') >= 4.5 ? '#FFFFFF' : self::INK;
    }

    /**
     * The colour itself if white text on it reaches 4.5:1; otherwise the same hue darkened
     * until it does. Used for buttons and text so light brand colours stay readable.
     */
    public static function accessible(string $hex): string
    {
        $hex = '#'.strtoupper(ltrim($hex, '#'));
        $rgb = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        for ($step = 0; $step < 40 && self::contrast($hex, '#FFFFFF') < 4.5; $step++) {
            $rgb = array_map(fn ($c) => (int) floor($c * 0.92), $rgb);
            $hex = sprintf('#%02X%02X%02X', ...$rgb);
        }

        return $hex;
    }

    /**
     * @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}
     */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            return [0, 0, 0];
        }

        return [self::byte(substr($hex, 0, 2)), self::byte(substr($hex, 2, 2)), self::byte(substr($hex, 4, 2))];
    }

    /**
     * @return int<0, 255>
     */
    private static function byte(string $pair): int
    {
        return max(0, min(255, (int) hexdec($pair)));
    }
}
