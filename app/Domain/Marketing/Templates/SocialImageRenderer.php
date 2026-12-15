<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Brand\Fonts;
use App\Domain\Storefront\Branding\Colours;
use GdImage;

/**
 * Social images for a listing in four sizes (square, portrait, story and link preview) and
 * four moments (just listed, new price, under offer, sold), drawn on the server with the
 * brand kit's fonts and colours (Inter by default).
 */
class SocialImageRenderer
{
    public const SIZES = [
        'square' => [1080, 1080],
        'portrait' => [1080, 1350],
        'story' => [1080, 1920],
        'link' => [1200, 630],
    ];

    public const MOMENTS = ['just_listed', 'price_update', 'under_offer', 'sold'];

    private string $regular;

    private string $bold;

    public function __construct()
    {
        $this->regular = resource_path('fonts/Inter-Regular.otf');
        $this->bold = resource_path('fonts/Inter-Bold.otf');
    }

    /**
     * @param  array{brand: array{name: string, colour: string, text: string, logo: string|null, lines: list<string>, fonts?: array{heading: string, body: string}, secondary?: string|null, accent?: string|null, disclaimer?: string|null}, listing: array<string, mixed>}  $data
     */
    public function render(array $data, string $size, string $moment, ?Layout $options = null): string
    {
        $options ??= Layout::defaults('social');
        [$w, $h] = self::SIZES[$size] ?? self::SIZES['square'];
        $b = $data['brand'];
        $l = $data['listing'];
        // The brand's fonts: body text in the body font, headings in the heading font's bold.
        $this->regular = Fonts::imageFile($b['fonts']['body'] ?? null, false);
        $this->bold = Fonts::imageFile($b['fonts']['heading'] ?? null, true);
        [$panelHex, $textHex] = $options->colour('background', $b);
        $im = imagecreatetruecolor($w, $h);
        $brand = $this->colour($im, $panelHex);
        $text = $this->colour($im, $textHex);
        $white = $this->colour($im, '#FFFFFF');
        imagefill($im, 0, 0, $brand);

        /** @var list<string> $photos */
        $photos = $l['photos'];
        $landscape = $size === 'link';
        // Photo area: left half for link previews, the top for the rest.
        [$px, $py, $pw, $ph] = $landscape ? [0, 0, (int) round($w * 0.55), $h] : [0, 0, $w, (int) round($h * match ($size) {
            'square' => 0.54, 'portrait' => 0.58, default => 0.6
        })];
        if ($options->preset === 'photo' && isset($photos[0])) {
            // Full photo, with the panel laid over it slightly see-through.
            $this->cover($im, $photos[0], 0, 0, $w, $h);
            [$r, $g, $bl] = Colours::rgb($panelHex);
            $veil = imagecolorallocatealpha($im, $r, $g, $bl, 22) ?: $brand;
            if ($landscape) {
                imagefilledrectangle($im, $pw, 0, $w, $h, $veil);
            } else {
                imagefilledrectangle($im, 0, $ph, $w, $h, $veil);
            }
        } elseif (isset($photos[0])) {
            $this->cover($im, $photos[0], $px, $py, $pw, $ph);
        }
        if (isset($photos[0]) && (($l['photos_altered'][0] ?? false) === true)) {
            // The cover photo was digitally altered: say so on the image, as the listing page does (Sprint 46.3).
            $tag = 'Digitally altered';
            $ts = 20 * ($landscape ? 0.8 : 0.9);
            $tb = imagettfbbox($ts, 0, $this->bold, $tag) ?: [0, 0, 0, 0, 0, 0, 0, 0];
            $tw = $tb[2] - $tb[0] + (int) ($ts * 1.2);
            $th = (int) ($ts * 2);
            $tx = $px + $pw - $tw - (int) ($ts * 0.8);
            $ty = ($options->preset === 'photo' && ! $landscape ? $ph : $py + $ph) - $th - (int) ($ts * 0.8);
            imagefilledrectangle($im, $tx, $ty, $tx + $tw, $ty + $th, imagecolorallocatealpha($im, 0, 0, 0, 40) ?: $brand);
            imagettftext($im, $ts, 0, $tx + (int) ($ts * 0.6), $ty + (int) ($th / 2 + $ts / 2), $white, $this->bold, $tag);
        }

        $pad = (int) round($w * ($landscape ? 0.035 : 0.06));
        $x = $landscape ? $pw + $pad : $pad;
        $inner = ($landscape ? $w - $pw : $w) - 2 * $pad;
        $y = $landscape ? $pad : $ph + $pad;
        $scale = $landscape ? 0.8 : ($size === 'story' ? 1.2 : 0.9);

        // Moment label, as a white pill on the photo (or at the top of the panel).
        $label = strtoupper(MarketingData::banner($moment, (bool) $l['rental']));
        $labelSize = 30 * $scale;
        $box = imagettfbbox($labelSize, 0, $this->bold, $label) ?: [0, 0, 0, 0, 0, 0, 0, 0];
        $lw = $box[2] - $box[0] + (int) (44 * $scale);
        $lh = (int) (64 * $scale);
        $lx = $landscape ? $x : $pad;
        $ly = $landscape ? $y : $pad;
        imagefilledrectangle($im, $lx, $ly, $lx + $lw, $ly + $lh, $white);
        imagettftext($im, $labelSize, 0, $lx + (int) (22 * $scale), $ly + (int) ($lh / 2 + $labelSize / 2), $this->colour($im, Colours::accessible($panelHex)), $this->bold, $label);
        if ($landscape) {
            $y += $lh + (int) (28 * $scale);
        }

        $price = (string) $l['price'];
        if ($options->has('price')) {
            $y = $this->lines($im, $price, $x, $y, $inner, 64 * $scale, $this->bold, $text, 1) + (int) (14 * $scale);
        }
        $y = $this->lines($im, (string) $l['address'], $x, $y, $inner, 34 * $scale, $this->bold, $text, 2) + (int) (10 * $scale);
        $facts = implode('   ·   ', (array) $l['facts']);
        if ($facts !== '' && $options->has('facts')) {
            $y = $this->lines($im, $facts, $x, $y, $inner, 28 * $scale, $this->regular, $text, 1) + (int) (10 * $scale);
        }
        if (($size === 'story' || $size === 'portrait') && $options->has('headline')) {
            $this->lines($im, (string) $l['headline'], $x, $y + (int) (10 * $scale), $inner, 30 * $scale, $this->regular, $text, $size === 'story' ? 4 : 2);
        }

        // Brand at the bottom of the panel.
        $foot = (int) (30 * $scale);
        $fy = $h - $pad;
        $fx = $x;
        if ($options->has('logo') && $b['logo'] !== null && ($logo = @imagecreatefromstring($b['logo'])) instanceof GdImage) {
            $lh2 = (int) (56 * $scale);
            $lw2 = (int) round(imagesx($logo) * $lh2 / max(1, imagesy($logo)));
            imagecopyresampled($im, $logo, $fx, $fy - $lh2, 0, 0, $lw2, $lh2, imagesx($logo), imagesy($logo));
            $fx += $lw2 + (int) (18 * $scale);
        }
        imagettftext($im, $foot * 0.8, 0, $fx, $fy - (int) (14 * $scale), $text, $this->bold, $this->fit((string) $b['name'], $inner - ($fx - $x), $foot * 0.8, $this->bold));

        ob_start();
        imagejpeg($im, null, 88);

        return (string) ob_get_clean();
    }

    private function cover(GdImage $im, string $jpeg, int $x, int $y, int $w, int $h): void
    {
        $src = @imagecreatefromstring($jpeg);
        if (! $src instanceof GdImage) {
            return;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($w / $sw, $h / $sh);
        $cw = (int) round($w / $scale);
        $ch = (int) round($h / $scale);
        imagecopyresampled($im, $src, $x, $y, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $w, $h, $cw, $ch);
    }

    /** Wrapped text from the top at $y; returns the y below the last line. */
    private function lines(GdImage $im, string $text, int $x, int $y, int $width, float $size, string $font, int $colour, int $maxLines): int
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->width($try, $size, $font) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = $this->fit($lines[$maxLines - 1].'…', $width, $size, $font);
        }
        foreach ($lines as $l) {
            $y += (int) round($size * 1.6);
            imagettftext($im, $size, 0, $x, $y, $colour, $font, $this->fit($l, $width, $size, $font));
        }

        return $y + (int) round($size * 0.3);
    }

    private function width(string $text, float $size, string $font): int
    {
        $box = imagettfbbox($size, 0, $font, $text) ?: [0, 0, 0, 0, 0, 0, 0, 0];

        return $box[2] - $box[0];
    }

    /** Shorten text with an ellipsis until it fits. */
    private function fit(string $text, int|float $width, float $size, string $font): string
    {
        while (mb_strlen($text) > 1 && $this->width($text, $size, $font) > $width) {
            $text = rtrim(mb_substr($text, 0, -2)).'…';
        }

        return $text;
    }

    private function colour(GdImage $im, string $hex): int
    {
        [$r, $g, $b] = Colours::rgb($hex);

        return (int) imagecolorallocate($im, $r, $g, $b);
    }
}
