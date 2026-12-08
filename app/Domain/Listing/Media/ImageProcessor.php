<?php

namespace App\Domain\Listing\Media;

use GdImage;
use InvalidArgumentException;

/**
 * Turns an uploaded photo into the sizes the storefront and portals use. Re-encoding drops all
 * metadata (location, camera, owner), after the EXIF orientation has been applied. Also runs
 * quick quality checks: too small for the portals, small, portrait, far from 4:3, very dark,
 * blurry. Also returns a perceptual hash, used to spot the same shot uploaded twice.
 */
class ImageProcessor
{
    /** Longest edge for each stored size. */
    public const SIZES = ['original' => 2400, 'large' => 1600, 'medium' => 800, 'thumb' => 400];

    /** The portals refuse photos smaller than this (realestate.com.au and Domain: 800 × 600). */
    public const PORTAL_MIN = [800, 600];

    /** Below this the portals show the photo, but soft (their recommended minimum is 1600 × 1200). */
    public const PORTAL_GOOD = [1600, 1200];

    /**
     * @return array{width: int, height: int, variants: array<string, string>, checks: list<array{key: string, message: string}>, phash: string}
     */
    public function process(string $bytes, bool $runChecks = true): array
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('This file is not a photo we can read. Please upload a JPEG, PNG or WebP.');
        }

        $image = $this->orient($image, $bytes);
        $width = imagesx($image);
        $height = imagesy($image);

        $variants = [];
        foreach (self::SIZES as $name => $edge) {
            $variants[$name] = $this->jpeg($this->fit($image, $edge));
        }

        return [
            'width' => $width,
            'height' => $height,
            'variants' => $variants,
            'checks' => $runChecks ? $this->checks($image, $width, $height) : [],
            'phash' => $this->hash($image),
        ];
    }

    private function orient(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };
        $rotated = $rotated instanceof GdImage ? $rotated : $image;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($rotated, IMG_FLIP_HORIZONTAL);
        }

        return $rotated;
    }

    private function fit(GdImage $image, int $edge): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $edge / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($nw, $nh);
        if (! $canvas instanceof GdImage) {
            throw new InvalidArgumentException('This photo is too large to process.');
        }
        // Transparent PNGs go on white, as JPEG has no transparency.
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $canvas;
    }

    private function jpeg(GdImage $image): string
    {
        ob_start();
        imageinterlace($image, true);
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @return list<array{key: string, message: string}>
     */
    private function checks(GdImage $image, int $width, int $height): array
    {
        $checks = [];
        // Compare the long and short edges, so a portrait photo is judged the same way.
        $long = max($width, $height);
        $short = min($width, $height);
        if ($long < self::PORTAL_MIN[0] || $short < self::PORTAL_MIN[1]) {
            $checks[] = ['key' => 'too_small', 'message' => "Too small for realestate.com.au and Domain ({$width}×{$height}); they need at least 800×600. Use the original photo from your phone or camera."];
        } elseif ($long < self::PORTAL_GOOD[0] || $short < self::PORTAL_GOOD[1]) {
            $checks[] = ['key' => 'small', 'message' => "Small ({$width}×{$height}). The portals recommend at least 1600×1200, so this one may look soft."];
        }
        if ($height > $width) {
            $checks[] = ['key' => 'portrait', 'message' => 'Portrait photo. Landscape photos fill the portal galleries better.'];
        } elseif ($height > 0 && ($width / $height < 1.2 || $width / $height > 1.8)) {
            $checks[] = ['key' => 'ratio', 'message' => 'Unusual shape. The portals show photos at 4:3, so the edges of this one will be cropped.'];
        }

        // Small greyscale sample for brightness and sharpness.
        $sample = $this->fit($image, 200);
        $sw = imagesx($sample);
        $sh = imagesy($sample);
        $grey = [];
        $sum = 0;
        for ($y = 0; $y < $sh; $y++) {
            for ($x = 0; $x < $sw; $x++) {
                $rgb = (int) imagecolorat($sample, $x, $y);
                $l = (int) round(0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF));
                $grey[$y][$x] = $l;
                $sum += $l;
            }
        }

        $mean = $sum / max(1, $sw * $sh);
        if ($mean < 55) {
            $checks[] = ['key' => 'dark', 'message' => 'Very dark. Open the blinds, turn the lights on and try again.'];
        }

        // Variance of the Laplacian: low means few sharp edges, which usually means blur.
        $values = [];
        for ($y = 1; $y < $sh - 1; $y++) {
            for ($x = 1; $x < $sw - 1; $x++) {
                $values[] = $grey[$y - 1][$x] + $grey[$y + 1][$x] + $grey[$y][$x - 1] + $grey[$y][$x + 1] - 4 * $grey[$y][$x];
            }
        }
        if ($values !== [] && $mean >= 55) {
            $avg = array_sum($values) / count($values);
            $variance = array_sum(array_map(fn ($v) => ($v - $avg) ** 2, $values)) / count($values);
            if ($variance < 30) {
                $checks[] = ['key' => 'blurry', 'message' => 'Looks blurry. Hold the phone steady, or wipe the lens, and try again.'];
            }
        }

        return $checks;
    }

    /**
     * Difference hash: shrink to 9×8 greys and record whether each pixel is brighter than the one
     * to its right. Near-identical photos differ in only a few of the 64 bits.
     */
    public function hash(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            $row = [];
            for ($x = 0; $x < 9; $x++) {
                $rgb = (int) imagecolorat($small, $x, $y);
                $row[] = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
            }
            for ($x = 0; $x < 8; $x++) {
                $bits .= $row[$x] > $row[$x + 1] ? '1' : '0';
            }
        }

        $hex = '';
        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex((int) bindec($nibble));
        }

        return $hex;
    }

    /** How many of the 64 bits differ between two hashes. */
    public static function distance(string $a, string $b): int
    {
        $distance = 0;
        for ($i = 0; $i < 16; $i++) {
            $distance += substr_count(decbin((int) hexdec($a[$i] ?? '0') ^ (int) hexdec($b[$i] ?? '0')), '1');
        }

        return $distance;
    }
}
