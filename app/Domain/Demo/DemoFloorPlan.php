<?php

namespace App\Domain\Demo;

/**
 * A clean, believable floor plan for a demo home (Sprint 51.4), drawn to the home's bedrooms, bathrooms
 * and car spaces, so demo listing pages show the floor plan section the way real ones do.
 */
final class DemoFloorPlan
{
    private const W = 1600;

    private const H = 1100;

    /** Metres per pixel: a 1300px wide home is about 15.6m. */
    private const SCALE = 0.012;

    public static function draw(int $beds, int $baths, bool $garage): string
    {
        $beds = min(5, max(1, $beds));
        $img = imagecreatetruecolor(self::W, self::H);
        $white = (int) imagecolorallocate($img, 255, 255, 255);
        $floor = (int) imagecolorallocate($img, 250, 247, 241);
        $wet = (int) imagecolorallocate($img, 236, 244, 247);
        $car = (int) imagecolorallocate($img, 240, 240, 240);
        $wall = (int) imagecolorallocate($img, 43, 43, 43);
        $ink = (int) imagecolorallocate($img, 33, 33, 33);
        $muted = (int) imagecolorallocate($img, 110, 110, 110);
        imagefill($img, 0, 0, $white);

        $font = resource_path('fonts/brand/fira-sans-Regular.ttf');
        $bold = resource_path('fonts/brand/fira-sans-Bold.ttf');
        // Wider for more bedrooms and a garage, centred on the page.
        $w = min(1300, 760 + 110 * $beds + ($garage ? 200 : 0));
        [$x0, $y0, $h] = [(int) ((self::W - $w) / 2), 120, 800];
        $top = 340;
        $rooms = [];

        // Top: the garage, then the bedrooms in a row (the main bedroom with its ensuite when there are two bathrooms).
        $x = $x0;
        if ($garage) {
            $rooms[] = ['Garage', $x, $y0, 320, $top, $car];
            $x += 320;
        }
        $bedW = (int) (($x0 + $w - $x) / $beds);
        for ($i = 1; $i <= $beds; $i++) {
            $bw = $i === $beds ? $x0 + $w - $x : $bedW;
            if ($i === 1 && $baths >= 2) {
                $rooms[] = ['Main bed', $x, $y0, $bw, $top - 120, $floor];
                $rooms[] = ['Ensuite', $x, $y0 + $top - 120, $bw, 120, $wet];
            } else {
                $rooms[] = [$i === 1 ? 'Main bed' : "Bed {$i}", $x, $y0, $bw, $top, $floor];
            }
            $x += $bw;
        }

        // Bottom: kitchen and dining, living, then the bathroom and laundry.
        $by = $y0 + $top;
        $bh = $h - $top;
        $kw = (int) ($w * 0.36);
        $lw = (int) ($w * 0.43);
        $rooms[] = ['Kitchen / dining', $x0, $by, $kw, $bh, $floor];
        $rooms[] = ['Living', $x0 + $kw, $by, $lw, $bh, $floor];
        $sw = $w - $kw - $lw;
        $rooms[] = ['Bath', $x0 + $kw + $lw, $by, $sw, (int) ($bh * 0.55), $wet];
        $rooms[] = ['Laundry', $x0 + $kw + $lw, $by + (int) ($bh * 0.55), $sw, $bh - (int) ($bh * 0.55), $wet];

        foreach ($rooms as [$name, $rx, $ry, $rw, $rh, $fill]) {
            imagefilledrectangle($img, $rx, $ry, $rx + $rw, $ry + $rh, $fill);
        }
        imagesetthickness($img, 6);
        foreach ($rooms as [, $rx, $ry, $rw, $rh]) {
            imagerectangle($img, $rx, $ry, $rx + $rw, $ry + $rh, $wall);
        }
        imagesetthickness($img, 12);
        imagerectangle($img, $x0, $y0, $x0 + $w, $y0 + $h, $wall);
        // Doorways: gaps in the walls between the hall and each room.
        imagesetthickness($img, 14);
        foreach ($rooms as [$name, $rx, $ry, $rw, $rh, $fill]) {
            if ($ry === $y0 && $name !== 'Ensuite') {
                imageline($img, $rx + (int) ($rw / 2) - 40, $y0 + $top, $rx + (int) ($rw / 2) + 40, $y0 + $top, $fill);
            }
        }
        imageline($img, $x0 + $kw + (int) ($lw / 2) - 55, $y0 + $h, $x0 + $kw + (int) ($lw / 2) + 55, $y0 + $h, $white); // front door

        foreach ($rooms as [$name, $rx, $ry, $rw, $rh]) {
            $cx = $rx + (int) ($rw / 2);
            $cy = $ry + (int) ($rh / 2);
            $size = $rw < 200 || $rh < 140 ? 20 : 26;
            self::centred($img, $bold, $size, $cx, $cy - 6, $name, $ink);
            $dims = number_format($rw * self::SCALE, 1).' x '.number_format($rh * self::SCALE, 1).' m';
            self::centred($img, $font, $size - 6, $cx, $cy + $size + 4, $dims, $muted);
        }

        $area = (int) round($w * self::SCALE * $h * self::SCALE);
        imagettftext($img, 30, 0, $x0, 1010, $ink, $bold, 'Floor plan');
        imagettftext($img, 22, 0, $x0, 1050, $muted, $font, "Total about {$area} m². Indicative only: measurements are approximate.");
        self::centred($img, $bold, 22, $x0 + $w - 30, 1010, 'N', $ink);
        imagesetthickness($img, 4);
        imageline($img, $x0 + $w - 30, 1022, $x0 + $w - 30, 1060, $ink);

        ob_start();
        imagepng($img, null, 6);

        return (string) ob_get_clean();
    }

    private static function centred(\GdImage $img, string $font, int $size, int $cx, int $cy, string $text, int $colour): void
    {
        $box = imagettfbbox($size, 0, $font, $text);
        $tw = $box !== false ? $box[2] - $box[0] : 0;
        imagettftext($img, $size, 0, $cx - (int) ($tw / 2), $cy, $colour, $font, $text);
    }
}
