<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website tiers (Sprint 30.1): a plan is priced flat (as before), per agent, or per agency with
 * some agents included and a price for each extra agent, plus an optional SRE-feed price. Only
 * active agents whose website is switched on are billed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_plans', function (Blueprint $table) {
            $table->string('pricing_model', 12)->default('flat');
            $table->unsignedInteger('included_agents')->nullable();
            $table->unsignedInteger('extra_agent_monthly_cents')->default(0);
            $table->unsignedInteger('extra_agent_yearly_cents')->default(0);
            $table->unsignedInteger('sre_feed_monthly_cents')->default(0);
            $table->unsignedInteger('sre_feed_yearly_cents')->default(0);
            // Stripe prices for the extra-agent and SRE-feed parts: {"extra_agent_month": {"id": "price_..", "cents": 1000}}.
            $table->json('stripe_component_prices')->nullable();
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->boolean('sre_feed')->default(false);
        });

        Schema::table('agency_subscriptions', function (Blueprint $table) {
            $table->unsignedInteger('billed_agents')->nullable();
            // Stripe subscription items beside the plan item: {"extra_agent": {"id": "si_..", "quantity": 2}}.
            $table->json('stripe_items')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agency_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['billed_agents', 'stripe_items']);
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn('sre_feed');
        });
        Schema::table('agency_plans', function (Blueprint $table) {
            $table->dropColumn([
                'pricing_model', 'included_agents', 'extra_agent_monthly_cents', 'extra_agent_yearly_cents',
                'sre_feed_monthly_cents', 'sre_feed_yearly_cents', 'stripe_component_prices',
            ]);
        });
    }
};
