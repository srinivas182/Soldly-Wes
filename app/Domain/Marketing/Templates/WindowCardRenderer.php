<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Brand\Fonts;

/**
 * Window cards for the office window (Sprint 12.2), A4 and A3 landscape, print-ready with 3 mm
 * bleed and crop marks. Two presets: the photo on the left, or across the top. Everything is
 * laid out on an A4 grid and scaled, so A3 is the same card, larger.
 */
class WindowCardRenderer
{
    /** Trim sizes in millimetres, landscape. */
    public const SIZES = ['a4' => [297, 210], 'a3' => [420, 297]];

    public const BLEED = 3;

    public function __construct(private readonly QrCode $qr) {}

    /**
     * @param  array{brand: array<string, mixed>, listing: array<string, mixed>}  $data
     */
    public function render(array $data, string $size, string $moment, ?Layout $options = null): string
    {
        $options ??= Layout::defaults('window_card');
        [$wMm, $hMm] = self::SIZES[$size] ?? self::SIZES['a4'];
        /** @var array{name: string, colour: string, secondary?: string|null, accent?: string|null, logo: string|null, lines: list<string>, fonts?: array{heading: string, body: string}} $b */
        $b = $data['brand'];
        $l = $data['listing'];
        [$band, $bandText] = $options->colour('band', $b);
        $k = $wMm / 297; // scale from the A4 grid
        $o = PdfDocument::mm(self::BLEED);
        $W = PdfDocument::mm($wMm);
        $H = PdfDocument::mm($hMm);
        $u = fn (float $v): float => $v * $k;

        $pdf = (new PdfDocument('Window card: '.$l['address']))
            ->useFonts(Fonts::pdf($b['fonts']['body'] ?? null, false), Fonts::pdf($b['fonts']['heading'] ?? null, true));
        $pdf->addPage($W + 2 * $o, $H + 2 * $o, $o);
        $pdf->rect(0, 0, $W + 2 * $o, $H + 2 * $o, '#FFFFFF');

        // Header band to the bleed: logo, name and the moment.
        $head = $u(58);
        $pdf->rect(0, 0, $W + 2 * $o, $o + $head, $band);
        $x = $o + $u(24);
        if ($b['logo'] !== null && ($logo = Images::jpegOn($b['logo'], $band, 500)) !== null) {
            $lh = $u(32);
            $ratio = Images::ratio($logo) ?? 1;
            $pdf->image($logo, $x, $o + ($head - $lh) / 2, $lh * $ratio, $lh);
            $x += $lh * $ratio + $u(12);
        }
        $pdf->text($x, $o + $head / 2 - $u(8), (string) $b['name'], $u(15), true, $bandText, maxWidth: $u(400));
        $banner = strtoupper(MarketingData::banner($moment, (bool) $l['rental']));
        $pdf->text($o + $W - $u(24), $o + $head / 2 - $u(12), $banner, $u(22), true, $bandText, 'right');

        /** @var list<string> $photos */
        $photos = $l['photos'];
        $top = $o + $head;
        $bottom = $o + $H - $u(46);
        if ($options->preset === 'hero_top') {
            $photoH = ($bottom - $top) * 0.52;
            if (isset($photos[0])) {
                $pdf->image($photos[0], 0, $top, $W + 2 * $o, $photoH);
            }
            $tx = $o + $u(24);
            $ty = $top + $photoH + $u(16);
            $tw = $W - $u(48) - ($options->has('qr') ? $u(110) : 0);
        } else {
            $photoW = $W * 0.56;
            if (isset($photos[0])) {
                $pdf->image($photos[0], 0, $top, $o + $photoW, $bottom - $top);
            }
            $tx = $o + $photoW + $u(20);
            $ty = $top + $u(18);
            $tw = $W - $photoW - $u(40);
        }

        // Price, address, facts, headline.
        $pdf->text($tx, $ty, (string) $l['price'], $u(22), true, $band, maxWidth: $tw);
        $ty += $u(30);
        $pdf->text($tx, $ty, (string) $l['address'], $u(13), true, '#10241F', maxWidth: $tw);
        $ty += $u(18);
        $pdf->text($tx, $ty, trim($l['type'].'   '.implode('  ·  ', (array) $l['facts'])), $u(10), false, '#4A5A55', maxWidth: $tw);
        $ty += $u(20);
        foreach (array_slice($pdf->wrap((string) $l['headline'], $tw, $u(14), true), 0, 2) as $line) {
            $pdf->text($tx, $ty, $line, $u(14), true, '#10241F');
            $ty += $u(18);
        }
        $ty += $u(4);

        // Elastic body: each part takes the room that is left, and drops out when there is none.
        $qrSize = $u(84);
        $reserve = ($options->preset === 'hero_left' && $options->has('qr') ? $qrSize + $u(26) : 0) + ($options->has('agent') && $l['agent'] !== null ? $u(40) : 0);
        $room = fn (): float => $bottom - $u(10) - $reserve - $ty;
        if ($options->has('description') && $room() > $u(30)) {
            $lines = $pdf->wrap((string) $l['description'], $tw, $u(9.5));
            foreach (array_slice(array_values(array_filter($lines, fn ($x) => $x !== '')), 0, max(0, (int) floor($room() / $u(13)) - ($options->has('features') ? 3 : 0))) as $line) {
                $pdf->text($tx, $ty, $line, $u(9.5), false, '#10241F');
                $ty += $u(13);
            }
            $ty += $u(6);
        }
        $features = (array) $l['features'];
        if ($options->has('features') && $features !== [] && $room() > $u(26)) {
            foreach (array_slice($pdf->wrap(implode('  ·  ', $features), $tw, $u(9)), 0, max(1, (int) floor($room() / $u(12)))) as $line) {
                $pdf->text($tx, $ty, $line, $u(9), false, '#4A5A55');
                $ty += $u(12);
            }
        }

        $agent = $l['agent'];
        if ($options->has('agent') && is_array($agent)) {
            $ay = $bottom - $u(10) - $u(34) - ($options->preset === 'hero_left' && $options->has('qr') ? $qrSize + $u(26) : 0);
            $ax = $tx;
            if (is_string($agent['photo'] ?? null) && ($photo = Images::jpegOn($agent['photo'], '#FFFFFF', 200)) !== null) {
                $pdf->image($photo, $ax, $ay, $u(32), $u(32));
                $ax += $u(40);
            }
            $pdf->text($ax, $ay + $u(2), (string) $agent['name'], $u(11), true, '#10241F', maxWidth: $tw - ($ax - $tx));
            $pdf->text($ax, $ay + $u(17), trim(($agent['phone'] ?? '').'   '.($agent['email'] ?? '')), $u(9), false, '#4A5A55', maxWidth: $tw - ($ax - $tx));
        }

        if ($options->has('qr')) {
            $url = (string) $l['url'];
            [$qx, $qy] = $options->preset === 'hero_top' ? [$o + $W - $u(24) - $qrSize, $top + ($bottom - $top) * 0.52 + $u(16)] : [$tx, $bottom - $u(10) - $qrSize - $u(14)];
            $pdf->qr($this->qr->matrix($url), $qx, $qy, $qrSize)->link($qx, $qy, $qrSize, $qrSize, $url);
            $pdf->text($qx, $qy + $qrSize + $u(3), $options->text('cta'), $u(7.5), false, '#4A5A55', maxWidth: $options->preset === 'hero_top' ? $qrSize : $tw);
        }

        // Foot band to the bleed: legal lines.
        $pdf->rect(0, $bottom, $W + 2 * $o, $o + $H - $bottom + $o, $band);
        $pdf->text($o + $u(24), $bottom + $u(12), implode('   ', $b['lines']), $u(8), false, $bandText, maxWidth: $W - $u(48));
        $pdf->text($o + $u(24), $bottom + $u(26), (string) $l['short_url'], $u(8), true, $bandText, maxWidth: $W - $u(48));
        $pdf->cropMarks($o);

        return $pdf->output();
    }
}
