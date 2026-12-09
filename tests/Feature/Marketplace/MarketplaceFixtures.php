<?php

namespace Tests\Feature\Marketplace;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\Models\StorefrontPaymentAccount;
use App\Models\User;
use Illuminate\Support\Str;

/** A ready-to-work Get Help agency, for the Sprint 10 tests. */
trait MarketplaceFixtures
{
    /**
     * @param  array<string, int>  $prices  task => dollars
     * @return array{0: Agency, 1: User}
     */
    protected function helpAgency(Suburb $suburb, array $prices = ['host_open_home' => 220, 'price_review' => 180, 'negotiate' => 990], string $name = 'Harbour Realty', string $plan = 'pro', ?int $radius = null): array
    {
        $agency = Agency::factory()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4))]);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['name' => "{$name} Principal"]);
        AgencySubscription::query()->create(['agency_id' => $agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4))]);
        StorefrontPaymentAccount::query()->create(['storefront_id' => $storefront->id, 'stripe_account_id' => 'acct_'.Str::lower(Str::random(8)), 'status' => 'active', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true]);
        AgentProfile::acrossAgencies()->create(['agency_id' => $agency->id, 'user_id' => $principal->id, 'slug' => Str::slug($name).'-agent-'.Str::lower(Str::random(4)), 'licence_number' => '20'.random_int(10000, 99999), 'licence_state' => $suburb->state, 'marketplace' => true]);
        $settings = AgencyMarketplace::query()->create(['agency_id' => $agency->id, 'active' => true, 'terms_accepted_at' => now(), 'base_suburb_id' => $radius !== null ? $suburb->id : null, 'radius_km' => $radius]);
        if ($radius === null) {
            $settings->suburbs()->sync([$suburb->id]);
        }
        foreach ($prices as $task => $dollars) {
            AgencyService::query()->create(['agency_id' => $agency->id, 'task_type' => $task, 'price_cents' => $dollars * 100, 'active' => true]);
        }

        return [$agency, $principal];
    }
}
