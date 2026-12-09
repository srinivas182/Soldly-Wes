<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Brand\Fonts;

/**
 * A4 brochures in three layouts, in the storefront's brand: Classic (photo, words, photo grid,
 * features, floor plan), Photo-led (a large photo and a strip of three first) and Compact (one
 * page with the essentials). Every page ends with a QR code to the listing page.
 */
class BrochureRenderer
{
    public const LAYOUTS = ['classic' => 'Classic', 'photo_led' => 'Photo-led', 'compact' => 'Compact'];

    private const W = 595.28;

    private const H = 841.89;

    private const M = 36;

    private const FOOTER = 78;

    private PdfDocument $pdf;

    private float $y = 0;

    /** @var array{brand: array{name: string, colour: string, text: string, logo: string|null, lines: list<string>, fonts?: array{heading: string, body: string}, secondary?: string|null, accent?: string|null, disclaimer?: string|null}, listing: array<string, mixed>} */
    private array $data;

    private Layout $options;

    private string $band = '#1F5C4A';

    private string $bandText = '#FFFFFF';

    public function __construct(private readonly QrCode $qr) {}

    /**
     * @param  array{brand: array{name: string, colour: string, text: string, logo: string|null, lines: list<string>, fonts?: array{heading: string, body: string}, secondary?: string|null, accent?: string|null, disclaimer?: string|null}, listing: array<string, mixed>}  $data
     */
    public function render(array $data, string $layout = 'classic', ?Layout $options = null): string
    {
        $options ??= Layout::defaults('brochure', $layout);
        $layout = $options->preset;
        $this->options = $options;
        [$this->band, $this->bandText] = $options->colour('band', $data['brand']);
        $this->data = $data;
        $l = $data['listing'];
        $this->pdf = (new PdfDocument((string) $l['address']))
            ->useFonts(Fonts::pdf($data['brand']['fonts']['body'] ?? null, false), Fonts::pdf($data['brand']['fonts']['heading'] ?? null, true));
        $this->page();
        /** @var list<string> $photos */
        $photos = $l['photos'];
        $inner = self::W - 2 * self::M;

        if ($layout === 'compact') {
            $this->compact($photos, $inner);
        } else {
            if (isset($photos[0])) {
                $heroHeight = $layout === 'photo_led' ? 400 : 300;
                $this->pdf->image($photos[0], 0, $this->y, self::W, $heroHeight);
                $this->ribbon($this->y + 16);
                $this->y += $heroHeight;
            }
            if ($layout === 'photo_led' && $options->has('photos') && count($photos) > 1) {
                $this->strip(array_slice($photos, 1, 3), 0, self::W, 110, 2);
            }
            $this->y += 22;
            $this->heading($inner);
            // The body sections, in the template's order; empty ones drop out.
            foreach ($options->slots as $slot) {
                if ($slot === 'description') {
                    $this->paragraphs((string) $l['description'], $inner, null);
                } elseif ($slot === 'photos' && $layout === 'classic' && count($photos) > 1) {
                    $this->grid(array_slice($photos, 1, 4), $inner);
                } elseif ($slot === 'features') {
                    $this->features($inner);
                } elseif ($slot === 'floor_plan' && is_string($l['plan'])) {
                    $this->plan($l['plan'], $inner);
                }
            }
        }

        $this->footer();

        return $this->pdf->output();
    }

    /**
     * @param  list<string>  $photos
     */
    private function compact(array $photos, float $inner): void
    {
        $l = $this->data['listing'];
        $top = $this->y + 18;
        if (isset($photos[0])) {
            $this->pdf->image($photos[0], self::M, $top, 300, 225);
        }
        $x = self::M + 316;
        $w = $inner - 316;
        $y = $top;
        $this->pdf->text($x, $y, (string) $l['price'], 20, true, $this->data['brand']['colour'], maxWidth: $w);
        $y += 30;
        foreach ($this->pdf->wrap((string) $l['address'], $w, 12, true) as $line) {
            $this->pdf->text($x, $y, $line, 12, true);
            $y += 16;
        }
        $this->pdf->text($x, $y + 2, (string) $l['type'], 10, false, '#4A5A55');
        $y += 18;
        $this->pdf->text($x, $y, implode('  ·  ', (array) $l['facts']), 10, true, maxWidth: $w);
        $y += 22;
        foreach (array_slice($this->pdf->wrap((string) $l['headline'], $w, 13, true), 0, 4) as $line) {
            $this->pdf->text($x, $y, $line, 13, true);
            $y += 17;
        }
        $this->y = max($top + 225, $y) + 18;
        if ($this->options->has('description')) {
            $this->paragraphs((string) $l['description'], $inner, 16);
        }
        if ($this->options->has('photos') && count($photos) > 1) {
            $this->strip(array_slice($photos, 1, 3), self::M, $inner, 120, 8);
        }
        $features = $this->options->has('features') ? (array) $l['features'] : [];
        if ($features !== [] && $this->y < self::H - self::FOOTER - 40) {
            $this->y += 10;
            foreach (array_slice($this->pdf->wrap('Features: '.implode(', ', $features), $inner, 9.5), 0, 3) as $line) {
                $this->pdf->text(self::M, $this->y, $line, 9.5);
                $this->y += 13;
            }
        }
    }

    private function heading(float $inner): void
    {
        $l = $this->data['listing'];
        $this->ensure(110);
        $this->pdf->text(self::M, $this->y, (string) $l['price'], 22, true, $this->data['brand']['colour'], maxWidth: $inner);
        $this->y += 32;
        $this->pdf->text(self::M, $this->y, (string) $l['address'], 14, true, maxWidth: $inner);
        $this->y += 20;
        $this->pdf->text(self::M, $this->y, trim($l['type'].'   '.implode('  ·  ', (array) $l['facts'])), 10.5, false, '#4A5A55', maxWidth: $inner);
        $this->y += 26;
        foreach ($this->pdf->wrap((string) $l['headline'], $inner, 16, true) as $line) {
            $this->ensure(22);
            $this->pdf->text(self::M, $this->y, $line, 16, true);
            $this->y += 21;
        }
        $this->y += 6;
    }

    private function paragraphs(string $text, float $inner, ?int $maxLines): void
    {
        $lines = $this->pdf->wrap($text, $inner, 10.5);
        if ($maxLines !== null && count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim((string) $lines[$maxLines - 1], ' .,;').'… (more online)';
        }
        foreach ($lines as $line) {
            $this->ensure(15);
            if ($line !== '') {
                $this->pdf->text(self::M, $this->y, $line, 10.5, false, '#1A1A1A');
            }
            $this->y += $line === '' ? 8 : 14.5;
        }
        $this->y += 12;
    }

    /**
     * @param  list<string>  $photos
     */
    private function grid(array $photos, float $inner): void
    {
        $gap = 10;
        $w = ($inner - $gap) / 2;
        $h = $w * 0.68;
        foreach (array_chunk($photos, 2) as $row) {
            $this->ensure($h + $gap);
            foreach ($row as $i => $photo) {
                $this->pdf->image($photo, self::M + $i * ($w + $gap), $this->y, $w, $h);
            }
            $this->y += $h + $gap;
        }
        $this->y += 8;
    }

    /**
     * @param  list<string>  $photos
     */
    private function strip(array $photos, float $x, float $width, float $height, float $gap): void
    {
        $count = max(1, count($photos));
        $w = ($width - $gap * ($count - 1)) / $count;
        $this->ensure($height);
        foreach ($photos as $i => $photo) {
            $this->pdf->image($photo, $x + $i * ($w + $gap), $this->y + ($gap > 4 ? $gap : 0), $w, $height);
        }
        $this->y += $height + ($gap > 4 ? $gap : 0);
    }

    private function features(float $inner): void
    {
        $features = (array) $this->data['listing']['features'];
        if ($features === []) {
            return;
        }
        $this->ensure(40);
        $this->pdf->text(self::M, $this->y, 'Features', 13, true);
        $this->y += 20;
        $col = $inner / 2;
        foreach (array_chunk($features, 2) as $pair) {
            $this->ensure(15);
            foreach ($pair as $i => $feature) {
                $this->pdf->rect(self::M + $i * $col, $this->y + 3.5, 3.5, 3.5, $this->band);
                $this->pdf->text(self::M + $i * $col + 10, $this->y, (string) $feature, 10, false, '#1A1A1A', maxWidth: $col - 16);
            }
            $this->y += 14.5;
        }
        $this->y += 12;
    }

    private function plan(string $plan, float $inner): void
    {
        $ratio = Images::ratio($plan) ?? 1.4;
        $h = min(360, $inner / $ratio);
        $w = $h * $ratio;
        $this->ensure($h + 30);
        $this->pdf->text(self::M, $this->y, 'Floor plan', 13, true);
        $this->y += 20;
        $this->pdf->image($plan, self::M + ($inner - $w) / 2, $this->y, $w, $h);
        $this->y += $h + 12;
    }

    private function ribbon(float $y): void
    {
        $status = (string) $this->data['listing']['status'];
        if (in_array($status, ['under_offer', 'sold', 'leased'], true)) {
            $label = MarketingData::banner($status === 'leased' ? 'sold' : $status, (bool) $this->data['listing']['rental']);
            $w = $this->pdf->width(strtoupper($label), 12, true) + 24;
            $this->pdf->rect(self::M, $y, $w, 24, $this->band);
            $this->pdf->text(self::M + 12, $y + 6, strtoupper($label), 12, true, $this->bandText);
        }
    }

    private function page(): void
    {
        $this->pdf->addPage(self::W, self::H);
        $b = $this->data['brand'];
        $this->pdf->rect(0, 0, self::W, 56, $this->band);
        $x = self::M;
        $logo = $b['logo'] !== null ? Images::jpegOn($b['logo'], $this->band, 400) : null;
        if ($logo !== null) {
            $ratio = Images::ratio($logo) ?? 1;
            $h = 32;
            $this->pdf->image($logo, $x, 12, $h * $ratio, $h);
            $x += $h * $ratio + 12;
        }
        $this->pdf->text($x, 20, $b['name'], 14, true, $this->bandText, maxWidth: self::W - $x - self::M);
        $this->y = 56;
    }

    private function ensure(float $height): void
    {
        if ($this->y + $height > self::H - self::FOOTER - 8) {
            $this->footer();
            $this->page();
            $this->y += 24;
        }
    }

    private function footer(): void
    {
        $b = $this->data['brand'];
        $l = $this->data['listing'];
        $top = self::H - self::FOOTER;
        $this->pdf->rect(0, $top, self::W, self::FOOTER, $this->band);
        $size = 58;
        $this->pdf->qr($this->qr->matrix((string) $l['url']), self::W - self::M - $size, $top + 10, $size);
        $this->pdf->link(self::W - self::M - $size, $top + 10, $size, $size, (string) $l['url']);
        $this->pdf->text(self::M, $top + 14, $this->options->text('cta'), 11, true, $this->bandText, maxWidth: self::W - 2 * self::M - $size - 12);
        $this->pdf->text(self::M, $top + 30, (string) $l['short_url'], 9.5, false, $this->bandText, maxWidth: 360);
        $this->pdf->text(self::M, $top + 46, implode('   ', $b['lines']), 8.5, false, $this->bandText, maxWidth: self::W - 2 * self::M - $size - 12);
        if (($b['disclaimer'] ?? null) !== null) {
            $this->pdf->text(self::M, $top + 60, (string) $b['disclaimer'], 7, false, $this->bandText, maxWidth: self::W - 2 * self::M - $size - 12);
        }
    }
}
