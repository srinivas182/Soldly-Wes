<?php

namespace Database\Factories;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Agency>
 */
class AgencyFactory extends Factory
{
    protected $model = Agency::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lastName().' Property';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'legal_name' => $name.' Pty Ltd',
            'abn' => (string) fake()->numerify('## ### ### ###'),
            'licence_number' => (string) fake()->numerify('#######'),
            'licence_state' => fake()->randomElement(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT']),
            'email' => fake()->unique()->companyEmail(),
            'phone' => '07 '.fake()->numerify('#### ####'),
            'status' => AgencyStatus::Active,
            'licence_verified_at' => now(),
            'private_selling_enabled' => true,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['status' => AgencyStatus::Pending, 'licence_verified_at' => null]);
    }
}
