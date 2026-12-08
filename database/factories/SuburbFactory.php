<?php

namespace Database\Factories;

use App\Domain\Geo\Models\Suburb;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Suburb>
 */
class SuburbFactory extends Factory
{
    protected $model = Suburb::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city(),
            'postcode' => (string) fake()->numberBetween(2000, 7999),
            'state' => fake()->randomElement(Suburb::STATES),
            'latitude' => (string) fake()->latitude(-38, -27),
            'longitude' => (string) fake()->longitude(115, 153),
        ];
    }
}
