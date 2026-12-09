<?php

namespace App\Domain\Marketing\Marketplace;

use App\Domain\Storefront\Branding\Colours;

/**
 * Made-up brands and listings for designing and reviewing marketplace templates (Sprint 12.3),
 * so a template is checked across very different brands and properties before agencies see it.
 * Photos are drawn on the fly; nothing here is a real property or agency.
 */
class SampleListings
{
    /** @var array<string, array{name: string, colour: string, secondary: string, accent: string, heading: string, body: string}> */
    public const BRANDS = [
        'harbour' => ['name' => 'Harbour Realty', 'colour' => '#0B3D2E', 'secondary' => '#F2E8D5', 'accent' => '#E07A1F', 'heading' => 'poppins', 'body' => 'inter'],
        'coastal' => ['name' => 'Coastal Property Co', 'colour' => '#1D4E89', 'secondary' => '#DCEBF7', 'accent' => '#F2A541', 'heading' => 'liberation-serif', 'body' => 'carlito'],
        'paper' => ['name' => 'Paperbark Estate Agents', 'colour' => '#F4D35E', 'secondary' => '#2E2E2E', 'accent' => '#8C1C13', 'heading' => 'fira-sans', 'body' => 'fira-sans'],
    ];

    /** @var array<string, string> */
    public const LISTINGS = ['house' => 'Family house with lots of detail', 'unit' => 'Small unit with little detail'];

    /**
     * Data shaped like MarketingData::for(), for a sample brand and listing.
     *
     * @return array{brand: array{name: string, colour: string, text: string, logo: string|null, lines: list<string>, fonts: array{heading: string, body: string}, secondary: string|null, accent: string|null, disclaimer: string|null}, listing: array<string, mixed>}
     */
    public static function data(string $brandKey = 'harbour', string $listingKey = 'house'): array
    {
        $b = self::BRANDS[$brandKey] ?? self::BRANDS['harbour'];
        $colour = Colours::accessible($b['colour']);
        $house = $listingKey !== 'unit';

        return [
            'brand' => [
                'name' => $b['name'], 'colour' => $colour, 'text' => Colours::textOn($colour), 'logo' => null,
                'lines' => [$b['name'].' Pty Ltd', 'Licence 000000 (NSW)  ·  ABN 00 000 000 000', '02 9000 0000  ·  hello@example.test'],
                'fonts' => ['heading' => $b['heading'], 'body' => $b['body']], 'secondary' => $b['secondary'], 'accent' => $b['accent'],
                'disclaimer' => 'Sample brand for previews only.',
            ],
            'listing' => [
                'headline' => $house ? 'Light-filled family home a short walk to the beach' : 'Neat one-bedroom unit',
                'price' => $house ? '$1,150,000 – $1,250,000' : 'Contact agent',
                'address' => $house ? '12 Example Street, Seaview NSW 2088' : '4/7 Sample Lane, Townsville QLD 4810',
                'suburb' => $house ? 'Seaview' : 'Townsville',
                'type' => $house ? 'House' : 'Unit',
                'status' => 'active',
                'facts' => $house ? ['4 beds', '2 baths', '2 cars', '612 m² land'] : ['1 bed', '1 bath'],
                'description' => $house ? str_repeat('Morning sun pours into the open-plan kitchen and living area, which opens to a covered deck and a flat lawn. ', 9) : 'A tidy unit close to shops and transport.',
                'features' => $house ? ['Air conditioning', 'Dishwasher', 'Solar panels', 'Outdoor entertaining', 'Built-in wardrobes', 'Garden shed'] : [],
                'photos' => array_map(fn (int $i) => self::photo($i), $house ? [0, 1, 2, 3, 4] : [5]),
                'plan' => null,
                'url' => 'https://example.test/property/sample',
                'short_url' => 'example.test',
                'rental' => false,
                'estimate_url' => 'https://example.test/estimate?from=just-sold',
                'agent' => $house ? ['name' => 'Alex Sample', 'title' => 'Sales agent', 'phone' => '0400 000 000', 'email' => 'alex@example.test', 'photo' => null] : null,
            ],
        ];
    }

    /** A soft sky-and-ground picture, different for each index. */
    private static function photo(int $i): string
    {
        $palettes = [[0x9EC5E8, 0xC9B79C], [0xF2C6A0, 0x7A8F6A], [0xB8D4E3, 0x8C7B6B], [0xDDE6EE, 0xA9B8A0], [0xE8D9C4, 0x6F7F8F], [0xCFD8DC, 0x90A4AE]];
        [$sky, $ground] = $palettes[$i % count($palettes)];
        $im = imagecreatetruecolor(1200, 900);
        for ($y = 0; $y < 900; $y++) {
            $t = $y / 900;
            $c = $y < 560 ? $sky : $ground;
            $shade = (int) round(($y < 560 ? $t : 1 - $t) * 30);
            $r = max(0, (($c >> 16) & 255) - $shade);
            $g = max(0, (($c >> 8) & 255) - $shade);
            $b = max(0, ($c & 255) - $shade);
            imageline($im, 0, $y, 1199, $y, (int) imagecolorallocate($im, $r, $g, $b));
        }
        // A simple house shape.
        imagefilledrectangle($im, 380, 420, 820, 700, (int) imagecolorallocate($im, 245, 241, 232));
        imagefilledpolygon($im, [340, 430, 600, 260, 860, 430], (int) imagecolorallocate($im, 90, 80, 76));
        imagefilledrectangle($im, 560, 560, 640, 700, (int) imagecolorallocate($im, 120, 90, 60));
        ob_start();
        imagejpeg($im, null, 80);

        return (string) ob_get_clean();
    }
}
