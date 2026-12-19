<?php

namespace App\Console\Commands;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Sprint 49.6: fills a load-test cell with agencies, agents and listings, so deploy/loadtest/cell-capacity.js
 * can measure one cell at full size (target 5,000 agencies). Only on a cell set up for load testing
 * (SOLDLY_LOADTEST=true) with no real people on it. Every sign-in is name@aN.load.test, password "password".
 * Safe to run again: agencies already made are skipped.
 */
class LoadTestSeed extends Command
{
    protected $signature = 'soldly:loadtest:seed {--agencies=5000} {--agents=4 : Agents per agency} {--listings=8 : Listings per agency}';

    protected $description = 'Fill a load-test cell with agencies, agents and listings (load-test cells only)';

    private const SUBURBS = [['Seaview', 'QLD', '4561'], ['Bayview', 'QLD', '4564'], ['Hillcrest', 'NSW', '2560'], ['Northbank', 'VIC', '3006'],
        ['Riverside', 'WA', '6000'], ['Parkside', 'SA', '5063'], ['Lakeside', 'TAS', '7000'], ['Greenvale', 'VIC', '3059']];

    public function handle(): int
    {
        if (! config('soldly.loadtest')) {
            $this->error('Not a load-test cell: set SOLDLY_LOADTEST=true on a cell made for load testing. Never run this on a live cell.');

            return self::FAILURE;
        }
        if (ResetDemo::realAccounts() > 0) {
            $this->error('This cell has real people on it (emails that are not .test). Load-test data is only made on an empty test cell.');

            return self::FAILURE;
        }
        $agencies = max(1, (int) $this->option('agencies'));
        $agents = max(1, (int) $this->option('agents'));
        $listings = max(0, (int) $this->option('listings'));
        $password = Hash::make('password');
        $bar = $this->output->createProgressBar($agencies);

        for ($a = 1; $a <= $agencies; $a++) {
            $email = "office@a{$a}.load.test";
            if (Agency::query()->where('email', $email)->exists()) {
                $bar->advance();

                continue;
            }
            DB::transaction(function () use ($a, $email, $agents, $listings, $password): void {
                [$suburb, $state, $postcode] = self::SUBURBS[$a % count(self::SUBURBS)];
                $agency = Agency::query()->forceCreate([
                    'name' => "Load Test Realty {$a}", 'slug' => "load-test-realty-{$a}", 'legal_name' => "Load Test Realty {$a} Pty Ltd",
                    'abn' => '51 824 753 556', 'licence_number' => (string) (1000000 + $a), 'licence_state' => $state, 'email' => $email,
                    'phone' => '07 0000 0000', 'status' => AgencyStatus::Active, 'licence_verified_at' => now(), 'private_selling_enabled' => true,
                ]);
                $team = [];
                for ($n = 0; $n <= $agents; $n++) {
                    $name = $n === 0 ? 'principal' : "agent{$n}";
                    $user = User::query()->forceCreate(['name' => ucfirst($name)." {$a}", 'email' => "{$name}@a{$a}.load.test", 'password' => $password, 'email_verified_at' => now()]);
                    $user->memberships()->create(['agency_id' => $agency->id, 'role' => $n === 0 ? AgencyRole::Principal : AgencyRole::Agent,
                        'status' => MembershipStatus::Active, 'joined_at' => now()]);
                    AgentProfile::query()->forceCreate(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => "{$name}-{$a}", 'title' => 'Sales agent', 'licence_state' => $state]);
                    $team[] = $user->id;
                }
                for ($l = 1; $l <= $listings; $l++) {
                    $price = (40 + (($a * 7 + $l * 13) % 120)) * 10000;
                    Listing::query()->forceCreate([
                        'agency_id' => $agency->id, 'lead_agent_id' => $team[$l % count($team)], 'listing_type' => ListingType::Sale,
                        'category' => PropertyCategory::Residential, 'property_type' => 'house', 'sale_method' => SaleMethod::PrivateTreaty,
                        'status' => ListingStatus::Active, 'listed_at' => now()->subDays($l), 'street_number' => (string) $l,
                        'street_name' => "Test Street {$a}", 'suburb_name' => $suburb, 'state' => $state, 'postcode' => $postcode,
                        'headline' => "Family home {$l} in {$suburb}", 'description' => 'A load-test listing. Three bedrooms, two bathrooms, a garden and a garage, close to shops and schools.',
                        'price_display' => '$'.number_format($price), 'price_min' => $price, 'price_max' => $price,
                        'bedrooms' => 1 + $l % 5, 'bathrooms' => 1 + $l % 3, 'car_spaces' => $l % 3,
                    ]);
                }
            });
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        $this->info("Load-test cell ready: {$agencies} agencies, {$agents} agents each, {$listings} listings each.");
        $this->line('Sign in as agent1@a1.load.test (password "password"). Run deploy/loadtest/cell-capacity.js with AGENCIES='.$agencies.'.');

        return self::SUCCESS;
    }
}
