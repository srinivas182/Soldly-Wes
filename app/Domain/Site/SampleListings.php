<?php

namespace App\Domain\Site;

/**
 * Example homes for a template preview when the agency has no listings yet (Sprint 30.7b). They are
 * shown only in the preview, marked as examples, and never on a live page.
 */
final class SampleListings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function cards(): array
    {
        $homes = [
            ['house-dusk-blue', '12 Example Street', 'Hillcrest', 'Offers over $1,250,000', 'house', 4, 2, 2, 'A family home with room to grow'],
            ['house-white-modern', '8 Sample Avenue', 'Seaview', '$1,690,000', 'house', 4, 3, 2, 'Light-filled modern living'],
            ['house-garden', '3 Demo Close', 'Parkside', '$895,000', 'house', 3, 2, 2, 'Quiet street, big backyard'],
            ['house-timber-modern', '21 Preview Road', 'Northbank', 'Contact agent', 'house', 5, 3, 2, 'Architect-designed and private'],
            ['house-cottage', '7 Example Lane', 'Old Town', '$745,000', 'house', 3, 1, 1, 'Character cottage, close to cafes'],
            ['apartments', '14/2 Sample Parade', 'Riverside', '$620,000', 'apartment', 2, 2, 1, 'City views and a short walk to the river'],
        ];

        return array_map(fn (array $h, int $i) => [
            'id' => 'example-'.$i,
            'url' => '#',
            'address' => "{$h[1]}, {$h[2]}",
            'suburb' => $h[2],
            'headline' => $h[8],
            'price' => $h[3],
            'status' => 'active',
            'status_label' => 'Example',
            'type' => $h[4],
            'beds' => $h[5],
            'baths' => $h[6],
            'cars' => $h[7],
            'land' => null,
            'photo' => "/images/site-templates/library/{$h[0]}.jpg",
            'photo_altered' => false,
            'example' => true,
        ], $homes, array_keys($homes));
    }

    /**
     * Example reviews for a template preview only, never shown on a live site.
     *
     * @return list<array{name: string, role: string, rating: int, text: string}>
     */
    public static function reviews(): array
    {
        return [
            ['name' => 'Priya', 'role' => 'Seller', 'rating' => 5, 'text' => 'They priced our home well, kept us updated every week and sold it in three weeks. We would use them again.'],
            ['name' => 'Tom', 'role' => 'Buyer', 'rating' => 5, 'text' => 'Honest answers, quick replies and no pressure. Buying our first home felt simple.'],
            ['name' => 'Mei', 'role' => 'Seller', 'rating' => 5, 'text' => 'Clear fees, great photos and a calm team on auction day. Better than we hoped.'],
        ];
    }
}
