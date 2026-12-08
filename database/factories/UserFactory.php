<?php

namespace Database\Factories;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\TwoFactor\Totp;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => ['platform_role' => PlatformRole::SuperAdmin]);
    }

    public function support(): static
    {
        return $this->state(fn (array $attributes) => ['platform_role' => PlatformRole::Support]);
    }

    /**
     * Two-step login set up and confirmed, with a known secret for tests.
     */
    public function withTwoFactor(string $secret = 'JBSWY3DPEHPK3PXP'): static
    {
        return $this->afterCreating(function (User $user) use ($secret): void {
            $user->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_recovery_codes' => ['AAAAA-BBBBB', 'CCCCC-DDDDD'],
                'two_factor_confirmed_at' => now(),
            ])->saveQuietly();
        });
    }

    /**
     * Make the user an active member of an agency.
     */
    public function memberOf(Agency $agency, AgencyRole $role = AgencyRole::Agent): static
    {
        return $this->afterCreating(function (User $user) use ($agency, $role): void {
            $user->memberships()->create([
                'agency_id' => $agency->id,
                'role' => $role,
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
            ]);
        });
    }

    /**
     * Helper for tests: the current code for the default test secret.
     */
    public static function currentTwoFactorCode(string $secret = 'JBSWY3DPEHPK3PXP'): string
    {
        return (new Totp)->codeAt($secret, time());
    }
}
