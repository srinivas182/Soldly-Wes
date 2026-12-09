<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Storefront\Branding\Colours;
use Illuminate\Validation\ValidationException;

/**
 * An elastic template's layout (Sprint 12.2): a preset for each kind of piece, which named slots
 * show and in what order, which brand colour each area uses and the wording of fixed text. Slots
 * grow, shrink or drop out by the renderer's rules, so one layout fits every listing; fonts and
 * colours always come from the brand kit, so a layout can't break the brand. Layouts are data,
 * never code.
 */
final class Layout
{
    public const COLOURS = ['primary', 'secondary', 'accent'];

    /**
     * What each kind of piece can change. Slots are listed in their default order; `ordered`
     * kinds let the order change too. Text keys map to their default wording.
     *
     * @var array<string, array{label: string, presets: array<string, string>, slots: array<string, string>, ordered: bool, colours: array<string, string>, text: array<string, string>}>
     */
    public const KINDS = [
        'brochure' => [
            'label' => 'Brochure (A4)',
            'presets' => ['classic' => 'Classic', 'photo_led' => 'Photo-led', 'compact' => 'Compact'],
            'slots' => ['description' => 'Description', 'photos' => 'More photos', 'features' => 'Features', 'floor_plan' => 'Floor plan'],
            'ordered' => true,
            'colours' => ['band' => 'Footer and labels'],
            'text' => ['cta' => 'Scan for every photo, to enquire or to make an offer'],
        ],
        'window_card' => [
            'label' => 'Window card (A4 and A3 landscape)',
            'presets' => ['hero_left' => 'Photo on the left', 'hero_top' => 'Photo across the top'],
            'slots' => ['description' => 'Description', 'features' => 'Features', 'agent' => 'Agent', 'qr' => 'QR code'],
            'ordered' => false,
            'colours' => ['band' => 'Band'],
            'text' => ['cta' => 'Scan to see every photo and book an inspection'],
        ],
        'sign' => [
            'label' => 'Signboard',
            'presets' => ['standard' => 'Standard'],
            'slots' => ['photos' => 'More photos', 'headline' => 'Headline', 'qr' => 'QR code'],
            'ordered' => false,
            'colours' => ['band' => 'Panel'],
            'text' => ['cta' => 'Scan to see inside, enquire or make an offer'],
        ],
        'social' => [
            'label' => 'Social images',
            'presets' => ['panel' => 'Photo and panel', 'photo' => 'Full photo'],
            'slots' => ['price' => 'Price', 'facts' => 'Bedrooms, bathrooms, cars', 'headline' => 'Headline (tall sizes)', 'logo' => 'Logo'],
            'ordered' => false,
            'colours' => ['background' => 'Panel'],
            'text' => [],
        ],
        'postcard' => [
            'label' => 'Letterbox postcard (A6, two sides)',
            'presets' => ['classic' => 'Classic'],
            'slots' => ['price' => 'Price', 'agent' => 'Agent', 'qr' => 'QR code'],
            'ordered' => false,
            'colours' => ['band' => 'Band'],
            'text' => ['cta_listed' => 'Come and see it. Scan for photos and inspection times.', 'cta_sold' => 'Thinking of selling? Scan to see what your home is worth.'],
        ],
        'dl_flyer' => [
            'label' => 'DL flyer (99 × 210 mm, two sides)',
            'presets' => ['classic' => 'Classic'],
            'slots' => ['price' => 'Price', 'description' => 'Description', 'agent' => 'Agent', 'qr' => 'QR code'],
            'ordered' => false,
            'colours' => ['band' => 'Band'],
            'text' => ['cta_listed' => 'Come and see it. Scan for photos and inspection times.', 'cta_sold' => 'Thinking of selling? Scan to see what your home is worth.'],
        ],
        'email' => [
            'label' => 'Listing email',
            'presets' => ['hero' => 'Big photo', 'simple' => 'Simple'],
            'slots' => ['price' => 'Price', 'facts' => 'Bedrooms, bathrooms, cars', 'description' => 'Description', 'agent' => 'Agent'],
            'ordered' => true,
            'colours' => ['button' => 'Header and button'],
            'text' => ['cta' => 'See the property'],
        ],
    ];

    /**
     * @param  list<string>  $slots  shown slots, in order
     * @param  array<string, string>  $colours  area => primary, secondary or accent
     * @param  array<string, string>  $text
     */
    private function __construct(public readonly string $kind, public readonly string $preset, public readonly array $slots, public readonly array $colours, public readonly array $text) {}

    public static function defaults(string $kind, ?string $preset = null): self
    {
        $spec = self::spec($kind);
        $preset = $preset !== null && isset($spec['presets'][$preset]) ? $preset : (string) array_key_first($spec['presets']);

        return new self($kind, $preset, array_keys($spec['slots']), array_map(fn () => 'primary', $spec['colours']), $spec['text']);
    }

    /**
     * From stored or submitted JSON. Unknown values are refused when $strict, else dropped.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public static function fromArray(string $kind, array $input, bool $strict = false): self
    {
        $spec = self::spec($kind);
        $fail = function (string $key, string $message) use ($strict): void {
            if ($strict) {
                throw ValidationException::withMessages(["layout.{$key}" => $message]);
            }
        };

        $preset = is_string($input['preset'] ?? null) ? $input['preset'] : null;
        if ($preset !== null && ! isset($spec['presets'][$preset])) {
            $fail('preset', 'Choose one of the layouts offered.');
            $preset = null;
        }
        $base = self::defaults($kind, $preset);

        $slots = $base->slots;
        if (isset($input['slots']) && is_array($input['slots'])) {
            $slots = [];
            foreach ($input['slots'] as $slot) {
                if (! is_string($slot) || ! isset($spec['slots'][$slot])) {
                    $fail('slots', 'A part of this template isn\'t recognised.');

                    continue;
                }
                if (! in_array($slot, $slots, true)) {
                    $slots[] = $slot;
                }
            }
            if (! $spec['ordered']) {
                $slots = array_values(array_intersect(array_keys($spec['slots']), $slots));
            }
        }

        $colours = $base->colours;
        foreach ((array) ($input['colours'] ?? []) as $area => $value) {
            if (! isset($spec['colours'][$area]) || ! in_array($value, self::COLOURS, true)) {
                $fail('colours', 'Choose a colour from your brand kit.');

                continue;
            }
            $colours[$area] = (string) $value;
        }

        $text = $base->text;
        foreach ((array) ($input['text'] ?? []) as $key => $value) {
            if (! isset($spec['text'][$key]) || ! is_string($value)) {
                $fail('text', 'This wording can\'t be changed.');

                continue;
            }
            $value = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));
            if (mb_strlen($value) > 120) {
                $fail("text.{$key}", 'Keep this to 120 characters.');
                $value = mb_substr($value, 0, 120);
            }
            $text[$key] = $value === '' ? $spec['text'][$key] : $value;
        }

        return new self($kind, $base->preset, $slots, $colours, $text);
    }

    /**
     * @return array{label: string, presets: array<string, string>, slots: array<string, string>, ordered: bool, colours: array<string, string>, text: array<string, string>}
     */
    public static function spec(string $kind): array
    {
        return self::KINDS[$kind] ?? throw new \InvalidArgumentException("Unknown kind of piece: {$kind}");
    }

    public function has(string $slot): bool
    {
        return in_array($slot, $this->slots, true);
    }

    public function text(string $key): string
    {
        return $this->text[$key] ?? (self::spec($this->kind)['text'][$key] ?? '');
    }

    /**
     * The colour for an area and the text colour on it, from the brand. Secondary and accent
     * fall back to the main colour when the kit has none; colours are darkened for readability.
     *
     * @param  array{colour: string, secondary?: string|null, accent?: string|null}  $brand
     * @return array{0: string, 1: string}
     */
    public function colour(string $area, array $brand): array
    {
        $choice = $this->colours[$area] ?? 'primary';
        $hex = match ($choice) {
            'secondary' => $brand['secondary'] ?? null,
            'accent' => $brand['accent'] ?? null,
            default => null,
        } ?? $brand['colour'];
        if ($choice !== 'primary') {
            // Secondary colours are often pale: keep them as they are and pick readable text.
            return [$hex, Colours::textOn($hex)];
        }

        return [Colours::accessible($hex), Colours::textOn(Colours::accessible($hex))];
    }

    /**
     * @return array{preset: string, slots: list<string>, colours: array<string, string>, text: array<string, string>}
     */
    public function toArray(): array
    {
        return ['preset' => $this->preset, 'slots' => $this->slots, 'colours' => $this->colours, 'text' => $this->text];
    }

    public function isDefault(): bool
    {
        return $this->toArray() === self::defaults($this->kind, $this->preset)->toArray();
    }
}
