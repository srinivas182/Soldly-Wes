<?php

namespace Database\Factories;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Listing>
 */
class ListingFactory extends Factory
{
    protected $model = Listing::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $min = fake()->numberBetween(40, 160) * 10000;

        return [
            'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential,
            'property_type' => 'house',
            'sale_method' => SaleMethod::PrivateTreaty,
            'street_number' => (string) fake()->numberBetween(1, 250),
            'street_name' => fake()->streetName(),
            'suburb_name' => fake()->city(),
            'state' => 'QLD',
            'postcode' => '4000',
            'latitude' => (string) fake()->latitude(-28, -27),
            'longitude' => (string) fake()->longitude(152.5, 153.5),
            'headline' => fake()->sentence(6),
            'description' => fake()->paragraphs(3, true),
            'price_display' => '$'.number_format($min).' - $'.number_format($min + 100000),
            'price_min' => $min,
            'price_max' => $min + 100000,
            'bedrooms' => fake()->numberBetween(1, 5),
            'bathrooms' => fake()->numberBetween(1, 3),
            'car_spaces' => fake()->numberBetween(0, 3),
            'land_area' => (string) fake()->numberBetween(300, 900),
            'land_area_unit' => 'sqm',
            'features' => fake()->randomElements(['pool', 'air_conditioning', 'solar_panels', 'dishwasher', 'built_in_robes'], 2),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ListingStatus::Active, 'listed_at' => now()->subDays(10)]);
    }

    public function rental(): static
    {
        return $this->state(fn (array $attributes) => [
            'listing_type' => ListingType::Rental,
            'sale_method' => null,
            'price_display' => '$650 per week',
            'price_min' => null,
            'price_max' => null,
            'rent_per_week' => 650,
            'bond' => 2600,
        ]);
    }

    /** Photos for the gallery (landscape, portal size) and a floor plan: ready to send for approval (Sprint 51.2). */
    public function complete(): static
    {
        return $this->afterCreating(function (Listing $listing): void {
            foreach (range(1, 5) as $i) {
                ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => "demo/photo-{$i}.jpg", 'variant_paths' => ['large' => "demo/photo-{$i}.jpg"],
                    'position' => $i, 'is_hero' => $i === 1, 'width' => 2400, 'height' => 1800, 'checks' => []]);
            }
            ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::FloorPlan, 'path' => 'demo/plan.jpg', 'position' => 1, 'is_hero' => false, 'checks' => []]);
        });
    }
}
