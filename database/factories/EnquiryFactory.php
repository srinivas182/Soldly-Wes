<?php

namespace Database\Factories;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enquiry>
 */
class EnquiryFactory extends Factory
{
    protected $model = Enquiry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => fake()->randomElement(EnquirySource::cases()),
            'status' => EnquiryStatus::New,
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => '04'.fake()->numerify('## ### ###'),
            'message' => fake()->sentence(12),
            'received_at' => now()->subMinutes(fake()->numberBetween(5, 600)),
        ];
    }
}
