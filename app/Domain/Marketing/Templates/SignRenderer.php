<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Brand\Fonts;

/**
 * Print-ready signboard artwork in the two common Australian sizes: 1200 × 900 mm (landscape)
 * and 600 × 900 mm (portrait). Each PDF page includes 3 mm bleed on every side; keep text away
 * from the edges. A large QR code takes passers-by to the listing page.
 */
class SignRenderer
{
    public const SIZES = ['1200x900' => [1200, 900], '600x900' => [600, 900]];

    public const BLEED = 3;

    public function __construct(private readonly QrCode $qr) {}

    /**
     * @param  array{brand: array{name: string, colour: string, text: string, logo: string|null, lines: list<string>, fonts?: array{heading: string, body: string}, secondary?: string|null, accent?: string|null, disclaimer?: string|null}, listing: array<string, mixed>}  $data
     */
    public function render(array $data, string $size, string $moment, ?Layout $options = null): string
    {
        $options ??= Layout::defaults('sign');
        [$wMm, $hMm] = self::SIZES[$size] ?? self::SIZES['1200x900'];
        $mm = fn (float $v): float => PdfDocument::mm($v);
        $b = $data['brand'];
        $l = $data['listing'];
        [$band, $bandText] = $options->colour('band', $b);
        $cta = $options->text('cta');
        /** @var list<string> $photos */
        $photos = $l['photos'];
        $pdf = (new PdfDocument('Signboard: '.$l['address']))
            ->useFonts(Fonts::pdf($b['fonts']['body'] ?? null, false), Fonts::pdf($b['fonts']['heading'] ?? null, true));
        $pdf->addPage($mm($wMm + 2 * self::BLEED), $mm($hMm + 2 * self::BLEED));
        $o = $mm(self::BLEED); // trim line offset
        $W = $mm($wMm);
        $H = $mm($hMm);
        $pdf->rect(0, 0, $W + 2 * $o, $H + 2 * $o, '#FFFFFF');
        $banner = strtoupper(MarketingData::banner($moment, (bool) $l['rental']));
        $url = (string) $l['url'];

        if ($size === '1200x900') {
            $panel = $W * 0.38;
            $photoW = $W - $panel;
            // Photos run to the bleed on the left, top and bottom.
            if (isset($photos[0])) {
                $pdf->image($photos[0], 0, 0, $photoW + $o, ($options->has('photos') ? $H * 0.66 : $H) + $o);
            }
            foreach ($options->has('photos') ? array_slice($photos, 1, 2) : [] as $i => $photo) {
                $pdf->image($photo, $i === 0 ? 0 : $o + $photoW / 2 + $mm(4), $o + $H * 0.66 + $mm(8), ($i === 0 ? $o : 0) + $photoW / 2 - $mm(4), $H * 0.34 - $mm(8) + $o);
            }
            $px = $o + $photoW;
            $pdf->rect($px, 0, $panel + $o, $H + 2 * $o, $band);
            $x = $px + $mm(40);
            $inner = $panel - $mm(80);
            $y = $o + $mm(50);
            $pdf->text($x, $y, $banner, $pdf->fit($banner, $inner, $mm(64), true), true, $bandText);
            $y += $mm(100);
            foreach ($options->has('headline') ? array_slice($pdf->wrap((string) $l['headline'], $inner, $mm(28), true), 0, 3) : [] as $line) {
                $pdf->text($x, $y, $line, $mm(28), true, $bandText);
                $y += $mm(36);
            }
            $y += $mm(8);
            $pdf->text($x, $y, implode('  ·  ', (array) $l['facts']), $mm(22), false, $bandText, maxWidth: $inner);
            $qr = min($inner, $mm(180));
            $qy = $o + $H - $mm(60) - $qr - $mm(40);
            if ($options->has('qr')) {
                $pdf->qr($this->qr->matrix($url), $x, $qy, $qr)->link($x, $qy, $qr, $qr, $url);
                $pdf->text($x, $qy + $qr + $mm(12), $cta, $mm(16), true, $bandText, maxWidth: $inner);
            }
            $pdf->text($x, $o + $H - $mm(48), $b['name'], $mm(14), true, $bandText, maxWidth: $inner);
            $pdf->text($x, $o + $H - $mm(28), implode('   ', $b['lines']), $mm(8), false, $bandText, maxWidth: $inner);
        } else {
            $bandH = $mm(150);
            $pdf->rect(0, 0, $W + 2 * $o, $o + $bandH, $band);
            $pdf->text($o + $W / 2, $o + $mm(40), $banner, $pdf->fit($banner, $W - $mm(60), $mm(60), true), true, $bandText, 'center');
            if (isset($photos[0])) {
                $pdf->image($photos[0], 0, $o + $bandH, $W + 2 * $o, $mm(320));
            }
            $y = $o + $bandH + $mm(340);
            $x = $o + $mm(30);
            $inner = $W - $mm(60);
            foreach ($options->has('headline') ? array_slice($pdf->wrap((string) $l['headline'], $inner, $mm(24), true), 0, 2) : [] as $line) {
                $pdf->text($x, $y, $line, $mm(24), true, '#10241F');
                $y += $mm(31);
            }
            $pdf->text($x, $y + $mm(4), implode('  ·  ', (array) $l['facts']), $mm(18), false, '#10241F', maxWidth: $inner);
            $qr = $mm(150);
            $qy = $o + $H - $mm(70) - $qr;
            if ($options->has('qr')) {
                $pdf->qr($this->qr->matrix($url), $o + ($W - $qr) / 2, $qy, $qr)->link($o + ($W - $qr) / 2, $qy, $qr, $qr, $url);
            }
            $pdf->rect(0, $o + $H - $mm(60), $W + 2 * $o, $mm(60) + $o, $band);
            $pdf->text($o + $W / 2, $o + $H - $mm(48), $options->has('qr') ? $cta : $b['name'], $mm(14), true, $bandText, 'center', $inner);
            $pdf->text($o + $W / 2, $o + $H - $mm(30), $b['name'].'   '.implode('   ', $b['lines']), $mm(7), false, $bandText, 'center', $inner);
        }

        return $pdf->output();
    }
}
