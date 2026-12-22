<?php

namespace Database\Seeders;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Marketing\AgentPricing;
use App\Domain\Shared\Features\FeatureManager;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Creates the feature flags and a first super admin. The super admin must set up
     * two-step login on first sign-in. Demo data (DemoSeeder) is added when SOLDLY_DEMO_DATA=true.
     */
    public function run(FeatureManager $features): void
    {
        $features->sync();
        $this->call([PortalSeeder::class, AgencyPlanSeeder::class, SellerPackageSeeder::class, StorefrontSeeder::class]);
        // Sprint 53.5: a fresh install or fresh start charges an agency fee plus a price per agent. The migration
        // that does this runs before the plans exist, so the 22 Dec fresh start was left on flat prices.
        app(AgentPricing::class)->apply();

        $email = (string) config('soldly.admin.email');

        if (User::query()->where('email', $email)->doesntExist()) {
            $configured = config('soldly.admin.password');
            $password = is_string($configured) && $configured !== '' ? $configured : Str::password(20);

            $admin = User::query()->create([
                'name' => 'SoldSolo Admin',
                'email' => $email,
                'password' => Hash::make($password),
            ]);
            $admin->forceFill([
                'platform_role' => PlatformRole::SuperAdmin,
                'email_verified_at' => now(),
            ])->save();

            // Never print the password: seeding runs in deploy logs (Sprint 19.1).
            $this->command->info("Super admin: {$email}. To sign in, run: php artisan soldly:admin {$email}");
        }

        if (config('soldly.demo_data')) {
            $this->call(DemoSeeder::class);
        }
    }
}
