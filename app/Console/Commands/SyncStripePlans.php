<?php

namespace App\Console\Commands;

use App\Domain\Agency\Subscriptions\StripePlanSync;
use App\Domain\Marketing\Models\AgencyPlan;
use Illuminate\Console\Command;

/** Creates or updates the Stripe product and prices for every agency plan. */
class SyncStripePlans extends Command
{
    protected $signature = 'soldly:plans:sync-stripe';

    protected $description = 'Create Stripe products and prices for the agency plans';

    public function handle(StripePlanSync $sync): int
    {
        foreach (AgencyPlan::query()->ordered()->get() as $plan) {
            $sync->sync($plan);
            $this->line("{$plan->name}: {$plan->stripe_monthly_price_id} / {$plan->stripe_yearly_price_id}");
        }

        return self::SUCCESS;
    }
}
