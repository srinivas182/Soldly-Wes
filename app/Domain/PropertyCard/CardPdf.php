<?php

namespace App\Domain\PropertyCard;

use App\Domain\Marketing\Templates\PdfDocument;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Support\Brand;
use Illuminate\Support\Carbon;

/**
 * The Property Card as a PDF for an insurer (Sprint 72.6): every room with photos, sizes and surfaces, and every
 * appliance; with or without prices and serial numbers. It is the owner's own record, never a valuation, and we never
 * say an insurer will accept it.
 */
class CardPdf
{
    public const FOOTER = 'Your own record of your home. It can help when you talk to your insurer. It is not a valuation, and each insurer decides for itself.';

    private const W = 595.28;

    private const H = 841.89;

    private const M = 46;

    private const INK = '#10241F';

    private const MUTED = '#5A6661';

    private PdfDocument $pdf;

    private float $y = 0;

    private int $page = 0;

    public function __construct(private readonly CardFiles $files) {}

    public function render(PropertyCard $card, bool $private): string
    {
        $this->pdf = new PdfDocument('Property Card');
        $this->page = 0;
        $this->newPage();
        $this->text('Property Card', 22, true);
        $this->text($card->address(), 13, true);
        $this->text('Made '.Carbon::now('Australia/Sydney')->format('j F Y').' with '.Brand::name().'. '.($private ? 'With prices and serial numbers.' : 'Without prices and serial numbers.'), 9, false, self::MUTED);
        $this->y += 8;
        $front = $card->front_file_id !== null ? PropertyCardFile::query()->find($card->front_file_id) : null;
        if ($front !== null) {
            $this->photo($front, 'large', self::W - 2 * self::M, 260);
        }
        $facts = array_filter([
            CardChoices::typeLabel($card->category, $card->property_type),
            $card->beds !== null ? $card->beds.($card->beds === 1 ? ' bedroom' : ' bedrooms') : null,
            $card->baths !== null ? $card->baths.($card->baths === 1 ? ' bathroom' : ' bathrooms') : null,
            $card->cars !== null ? $card->cars.($card->cars === 1 ? ' car space' : ' car spaces') : null,
            $card->land_m2 !== null ? 'land '.self::num($card->land_m2).' sqm' : null,
            $card->house_m2 !== null ? 'house '.self::num($card->house_m2).' sqm' : null,
        ]);
        $this->text(implode(' · ', $facts), 10.5);
        $extra = array_filter([
            $card->hot_water !== null ? 'Hot water: '.$card->hot_water : null,
            ($card->power ?? []) !== [] ? 'Power: '.implode(', ', $card->power ?? []) : null,
        ]);
        if ($extra !== []) {
            $this->text(implode(' · ', $extra), 10);
        }
        $features = $this->featureLabels($card);
        if ($features !== []) {
            $this->para('Features: '.implode(', ', $features), 9.5);
        }

        $things = $card->things()->get();
        foreach ($card->rooms()->with('photos')->get() as $room) {
            $this->room($room, array_values($things->where('property_card_room_id', $room->id)->all()), $private);
        }
        $loose = $things->whereNull('property_card_room_id')->values()->all();
        if ($loose !== []) {
            $this->heading('Appliances not in a room');
            foreach ($loose as $thing) {
                $this->thing($thing, $private);
            }
        }
        if ($private) {
            $total = $things->sum(fn (PropertyCardThing $t) => (float) ($t->price ?? 0));
            if ($total > 0) {
                $this->y += 6;
                $this->text('Paid for the appliances listed: $'.number_format($total, 2).' (what you paid, not what it costs to buy them again).', 10, true);
            }
        }

        return $this->pdf->output();
    }

    /** @param list<PropertyCardThing> $things */
    private function room(PropertyCardRoom $room, array $things, bool $private): void
    {
        if ($room->photos->isEmpty() && $room->area() === null && $room->floor === null && $room->walls === null && $things === [] && ($room->extras ?? []) === []) {
            $this->text($room->label().': not filled in yet', 9.5, false, self::MUTED); // one line, not a bare heading

            return;
        }
        $this->heading($room->label());
        $photos = $room->photos->take(3)->values();
        if ($photos->isNotEmpty()) {
            $w = (self::W - 2 * self::M - 2 * 8) / 3;
            $this->ensure(112);
            $x = self::M;
            foreach ($photos as $p) {
                $this->photoAt($p, 'thumb', $x, $this->y, $w, 104);
                $x += $w + 8;
            }
            $this->y += 112;
        }
        $size = array_filter([
            $room->long_m !== null && $room->wide_m !== null ? self::num($room->long_m).' × '.self::num($room->wide_m).' m' : null,
            $room->area() !== null ? self::num($room->area()).' sqm' : null,
            $room->ceiling_m !== null ? 'ceiling '.self::num($room->ceiling_m).' m' : null,
        ]);
        if ($size !== []) {
            $this->text('Size: '.implode(', ', $size), 10);
        }
        $surfaces = array_filter(['Floor' => $room->floor, 'Walls' => $room->walls, 'Benchtop' => $room->bench, 'Ceiling' => $room->ceiling]);
        if ($surfaces !== []) {
            $this->para(implode(' · ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($surfaces), $surfaces)), 10);
        }
        $more = array_filter([
            ($room->heating ?? []) !== [] ? 'Heating and cooling: '.implode(', ', $room->heating ?? []) : null,
            $room->window_type !== null || $room->window_cover !== null ? 'Windows: '.implode(', ', array_filter([$room->window_type, $room->window_cover, $room->window_size, $room->window_locks === true ? 'locks' : null])) : null,
            $room->storage !== null ? 'Storage: '.$room->storage : null,
        ]);
        foreach ($more as $line) {
            $this->para($line, 9.5);
        }
        foreach ($room->extras ?? [] as $extra) {
            $this->para($extra['name'].($extra['value'] !== '' ? ': '.$extra['value'] : ''), 9.5);
        }
        foreach ($things as $thing) {
            $this->thing($thing, $private);
        }
        $this->y += 4;
    }

    private function thing(PropertyCardThing $t, bool $private): void
    {
        $bits = array_filter([
            $t->brand, $t->model, $t->power,
            $t->bought_on !== null ? 'bought '.$t->bought_on->format('M Y') : null,
            $t->warranty_until !== null ? 'warranty to '.$t->warranty_until->format('j M Y') : null,
            $t->stays ? 'stays with the home' : null,
            $private && $t->price !== null ? 'paid $'.number_format((float) $t->price, 2) : null,
            $private && $t->serial !== null ? 'serial '.$t->serial : null,
        ]);
        $this->para('• '.$t->name.($bits !== [] ? ': '.implode(', ', $bits) : ''), 9.5, 10);
    }

    /** @return list<string> */
    private function featureLabels(PropertyCard $card): array
    {
        $labels = [];
        foreach (CardChoices::features($card->category) as $items) {
            foreach ($items as $key => $label) {
                if (in_array($key, $card->features ?? [], true)) {
                    $labels[] = $label;
                }
            }
        }

        return $labels;
    }

    private function heading(string $text): void
    {
        $this->ensure(60);
        $this->y += 10;
        $this->pdf->line(self::M, $this->y, self::W - self::M, $this->y, 0.6, '#E7E3DA');
        $this->y += 8;
        $this->text($text, 14, true);
    }

    private function photo(PropertyCardFile $file, string $size, float $w, float $h): void
    {
        $this->ensure($h + 10);
        $this->photoAt($file, $size, self::M, $this->y, $w, $h);
        $this->y += $h + 10;
    }

    private function photoAt(PropertyCardFile $file, string $size, float $x, float $y, float $w, float $h): void
    {
        $jpeg = $this->files->read($file, $size);
        $info = @getimagesizefromstring($jpeg);
        if ($info === false) {
            return;
        }
        // Fit inside the box, keeping the shape.
        $scale = min($w / max(1, $info[0]), $h / max(1, $info[1]));
        $dw = $info[0] * $scale;
        $dh = $info[1] * $scale;
        $this->pdf->image($jpeg, $x + ($w - $dw) / 2, $y + ($h - $dh) / 2, $dw, $dh);
    }

    private function text(string $text, float $size, bool $bold = false, string $hex = self::INK): void
    {
        $this->ensure($size * 1.6);
        $this->pdf->text(self::M, $this->y, $text, $size, $bold, $hex, maxWidth: self::W - 2 * self::M);
        $this->y += $size * 1.5;
    }

    private function para(string $text, float $size, float $indent = 0): void
    {
        foreach ($this->pdf->wrap($text, self::W - 2 * self::M - $indent, $size) as $line) {
            $this->ensure($size * 1.6);
            $this->pdf->text(self::M + $indent, $this->y, $line, $size, false, self::INK);
            $this->y += $size * 1.45;
        }
    }

    private function ensure(float $space): void
    {
        if ($this->y + $space > self::H - self::M - 24) {
            $this->newPage();
        }
    }

    private function newPage(): void
    {
        $this->pdf->addPage(self::W, self::H);
        $this->page++;
        foreach ($this->pdf->wrap(self::FOOTER, self::W - 2 * self::M - 30, 7.5) as $i => $line) {
            $this->pdf->text(self::M, self::H - self::M + $i * 10, $line, 7.5, false, self::MUTED);
        }
        $this->pdf->text(self::W - self::M, self::H - self::M, (string) $this->page, 7.5, false, self::MUTED, 'right');
        $this->y = self::M;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
