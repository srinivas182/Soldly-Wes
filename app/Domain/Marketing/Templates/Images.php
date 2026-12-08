<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Storefront\Branding\Colours;
use GdImage;

/** Small image helpers shared by the print and social renderers. */
class Images
{
    /** Any image (PNG logo with transparency, WebP, JPEG) as a JPEG on a solid background. */
    public static function jpegOn(string $bytes, string $background, int $maxEdge = 800): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src instanceof GdImage) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxEdge / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        [$r, $g, $b] = Colours::rgb($background);
        imagefill($out, 0, 0, (int) imagecolorallocate($out, $r, $g, $b));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($out, null, 90);

        return (string) ob_get_clean();
    }

    /**
     * Width over height of an image, or null when it cannot be read.
     */
    public static function ratio(string $bytes): ?float
    {
        $info = @getimagesizefromstring($bytes);

        return $info === false || $info[1] === 0 ? null : $info[0] / $info[1];
    }
}
