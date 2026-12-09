<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Brand\Fonts;

/**
 * Letterbox pieces (Sprint 12.2): an A6 postcard and a DL flyer, both two-sided and print-ready
 * with 3 mm bleed and crop marks. Just listed sends people to the listing; just sold sends
 * neighbours to the storefront's price estimate, so the sale brings in seller leads.
 */
class PrintCardRenderer
{
    /** Trim sizes in millimetres. */
    public const SIZES = ['postcard' => [148, 105], 'dl_flyer' => [99, 210]];

    public const BLEED = 3;

    public function __construct(private readonly QrCode $qr) {}

    /**
     * @param  array{brand: array<string, mixed>, listing: array<string, mixed>}  $data
     */
    public function render(array $data, string $kind, string $moment, ?Layout $options = null): string
    {
        $options ??= Layout::defaults($kind);
        [$wMm, $hMm] = self::SIZES[$kind] ?? self::SIZES['postcard'];
        /** @var array{name: string, colour: string, secondary?: string|null, accent?: string|null, logo: string|null, lines: list<string>, fonts?: array{heading: string, body: string}} $b */
        $b = $data['brand'];
        $l = $data['listing'];
        [$band, $bandText] = $options->colour('band', $b);
        $sold = $moment === 'sold';
        $o = PdfDocument::mm(self::BLEED);
        $W = PdfDocument::mm($wMm);
        $H = PdfDocument::mm($hMm);
        $mm = fn (float $v): float => PdfDocument::mm($v);
        /** @var list<string> $photos */
        $photos = $l['photos'];

        $pdf = (new PdfDocument(($sold ? 'Just sold: ' : 'Just listed: ').$l['address']))
            ->useFonts(Fonts::pdf($b['fonts']['body'] ?? null, false), Fonts::pdf($b['fonts']['heading'] ?? null, true));

        // Front: the photo to the bleed, the moment, and a band with the suburb and price.
        $pdf->addPage($W + 2 * $o, $H + 2 * $o, $o);
        $pdf->rect(0, 0, $W + 2 * $o, $H + 2 * $o, $band);
        $bandH = $kind === 'postcard' ? $mm(28) : $mm(46);
        if (isset($photos[0])) {
            $pdf->image($photos[0], 0, 0, $W + 2 * $o, $o + $H - $bandH);
        }
        $banner = strtoupper(MarketingData::banner($moment, (bool) $l['rental']));
        $pdf->rect($o + $mm(5), $o + $mm(5), $pdf->width($banner, $mm(4.2), true) + $mm(6), $mm(8), '#FFFFFF');
        $pdf->text($o + $mm(8), $o + $mm(6.6), $banner, $mm(4.2), true, $band);
        $y = $o + $H - $bandH + $mm(5);
        $inner = $W - $mm(10);
        $pdf->text($o + $mm(5), $y, ($sold ? 'Sold in ' : '').$l['suburb'], $mm(6), true, $bandText, maxWidth: $inner);
        $y += $mm(8);
        if ($options->has('price') && ! $sold) {
            $pdf->text($o + $mm(5), $y, (string) $l['price'], $mm(4.6), true, $bandText, maxWidth: $inner);
            $y += $mm(6.5);
        } elseif ($sold && $options->has('price') && str_starts_with((string) $l['price'], 'Sold for')) {
            $pdf->text($o + $mm(5), $y, (string) $l['price'], $mm(4.6), true, $bandText, maxWidth: $inner);
            $y += $mm(6.5);
        }
        $pdf->text($o + $mm(5), $y, implode('  ·  ', (array) $l['facts']), $mm(3.6), false, $bandText, maxWidth: $inner);
        $pdf->cropMarks($o);

        // Back: brand, the message, a QR code, the agent and the legal lines.
        $pdf->addPage($W + 2 * $o, $H + 2 * $o, $o);
        $pdf->rect(0, 0, $W + 2 * $o, $H + 2 * $o, '#FFFFFF');
        $head = $mm(14);
        $pdf->rect(0, 0, $W + 2 * $o, $o + $head, $band);
        $x = $o + $mm(5);
        if ($b['logo'] !== null && ($logo = Images::jpegOn($b['logo'], $band, 400)) !== null) {
            $lh = $mm(8);
            $ratio = Images::ratio($logo) ?? 1;
            $pdf->image($logo, $x, $o + ($head - $lh) / 2, min($lh * $ratio, $mm(40)), $lh);
            $x += min($lh * $ratio, $mm(40)) + $mm(3);
        }
        $pdf->text($x, $o + $head / 2 - $mm(2), (string) $b['name'], $mm(4), true, $bandText, maxWidth: $W - ($x - $o) - $mm(5));

        $y = $o + $head + $mm(6);
        $qrSize = $kind === 'postcard' ? $mm(26) : $mm(34);
        $textW = $kind === 'postcard' && $options->has('qr') ? $W - $mm(15) - $qrSize : $inner;
        $title = $sold ? (str_starts_with((string) $l['address'], 'Sold in ') ? 'Just sold in '.$l['suburb'] : 'Just sold: '.$l['address']) : (string) $l['headline'];
        foreach (array_slice($pdf->wrap($title, $textW, $mm(4.6), true), 0, 3) as $line) {
            $pdf->text($o + $mm(5), $y, $line, $mm(4.6), true, '#10241F');
            $y += $mm(6);
        }
        $y += $mm(1);
        if (! $sold) {
            $pdf->text($o + $mm(5), $y, (string) $l['address'], $mm(3.4), false, '#4A5A55', maxWidth: $textW);
            $y += $mm(5.5);
        }
        if ($kind === 'dl_flyer' && $options->has('description') && ! $sold) {
            foreach (array_slice(array_values(array_filter($pdf->wrap((string) $l['description'], $textW, $mm(3.2)), fn ($x) => $x !== '')), 0, 12) as $line) {
                $pdf->text($o + $mm(5), $y, $line, $mm(3.2), false, '#10241F');
                $y += $mm(4.4);
            }
            $y += $mm(2);
        }
        $cta = $options->text($sold ? 'cta_sold' : 'cta_listed');
        foreach (array_slice($pdf->wrap($cta, $textW, $mm(3.6), true), 0, 3) as $line) {
            $pdf->text($o + $mm(5), $y, $line, $mm(3.6), true, $band);
            $y += $mm(4.8);
        }

        if ($options->has('qr')) {
            $url = $sold ? (string) $l['estimate_url'] : (string) $l['url'];
            [$qx, $qy] = $kind === 'postcard' ? [$o + $W - $mm(5) - $qrSize, $o + $head + $mm(6)] : [$o + ($W - $qrSize) / 2, $y + $mm(4)];
            $pdf->qr($this->qr->matrix($url), $qx, $qy, $qrSize)->link($qx, $qy, $qrSize, $qrSize, $url);
        }

        $foot = $o + $H - $mm(14);
        $agent = $l['agent'];
        if ($options->has('agent') && is_array($agent)) {
            $ay = $foot - $mm(12);
            $ax = $o + $mm(5);
            if (is_string($agent['photo'] ?? null) && ($photo = Images::jpegOn($agent['photo'], '#FFFFFF', 160)) !== null) {
                $pdf->image($photo, $ax, $ay, $mm(10), $mm(10));
                $ax += $mm(12);
            }
            $pdf->text($ax, $ay + $mm(0.5), (string) $agent['name'], $mm(3.4), true, '#10241F', maxWidth: $W - ($ax - $o) - $mm(5));
            $pdf->text($ax, $ay + $mm(5), (string) ($agent['phone'] ?? $agent['email'] ?? ''), $mm(3), false, '#4A5A55', maxWidth: $W - ($ax - $o) - $mm(5));
        }
        $pdf->rect(0, $foot, $W + 2 * $o, $H + 2 * $o - $foot, $band);
        $legal = $pdf->wrap(implode('   ', $b['lines']), $inner, $mm(2.4));
        $ly = $foot + $mm(3);
        foreach (array_slice($legal, 0, 3) as $line) {
            $pdf->text($o + $mm(5), $ly, $line, $mm(2.4), false, $bandText);
            $ly += $mm(3.2);
        }
        $pdf->cropMarks($o);

        return $pdf->output();
    }
}
