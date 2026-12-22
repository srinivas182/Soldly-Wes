<?php

use App\Domain\Marketing\AgentPricing;
use App\Domain\Marketing\Models\AgencyPlan;
use Illuminate\Database\Migrations\Migration;

/**
 * Sprint 53.5 (owner, 22 Dec 2026): Soldly is priced per agency plus per agent, with a $100 agency fee.
 * Plans still on a flat price (left by the 22 Dec fresh start) move to that model. Plans already priced
 * per agency keep HQ's prices; only an agency fee still at the old $50 default becomes $100.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (AgencyPlan::query()->where('pricing_model', '!=', AgencyPlan::PER_AGENCY)->whereIn('slug', array_keys(AgentPricing::PLANS))->exists()) {
            app(AgentPricing::class)->apply();

            return;
        }
        AgencyPlan::query()->whereIn('slug', array_keys(AgentPricing::PLANS))->where('pricing_model', AgencyPlan::PER_AGENCY)
            ->where('monthly_price_cents', 5000)->update(['monthly_price_cents' => AgentPricing::AGENCY_MONTHLY_CENTS, 'yearly_price_cents' => AgentPricing::AGENCY_MONTHLY_CENTS * 10]);
    }

    public function down(): void
    {
        // Prices are edited in Admin → Pricing; nothing to undo automatically.
    }
};
