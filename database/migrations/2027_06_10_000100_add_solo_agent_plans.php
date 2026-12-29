<?php

use App\Domain\Marketing\AgentPricing;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans for licensed agents who trade in their own name (Sprint 69.1, owner 29 Dec 2026). Each plan is for one
 * person: one member, one office, no private-sale packages. The default prices are the owner's starting point;
 * HQ changes them in Admin → Pricing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_plans', function (Blueprint $table): void {
            $table->string('audience', 10)->default('agency')->index();
        });

        $sort = (int) DB::table('agency_plans')->max('sort_order');
        foreach (SoloPlans::PLANS as $slug => [$name, $monthly, $summary, $features, $highlighted]) {
            if (DB::table('agency_plans')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('agency_plans')->insert([
                'slug' => $slug, 'name' => $name, 'summary' => $summary, 'audience' => 'solo',
                'monthly_price_cents' => $monthly, 'yearly_price_cents' => $monthly * 10, 'trial_days' => 14,
                'max_offices' => 1, 'max_members' => 1, 'features' => json_encode(array_map(AgentPricing::line(...), $features)),
                'highlighted' => $highlighted, 'sort_order' => ++$sort, 'active' => true, 'pricing_model' => 'flat', 'price_on_application' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // What each solo plan leaves out, unless HQ already set it (Admin → Agent tools).
        $settings = app(Settings::class);
        $off = (array) $settings->get('agent_tools.off_by_plan', []);
        foreach (SoloPlans::TOOLS_OFF as $slug => $tools) {
            $off[$slug] ??= $tools;
        }
        $settings->set('agent_tools.off_by_plan', $off);
    }

    public function down(): void
    {
        DB::table('agency_plans')->where('audience', 'solo')->whereNotExists(
            fn ($q) => $q->select(DB::raw(1))->from('agency_subscriptions')->whereColumn('agency_subscriptions.agency_plan_id', 'agency_plans.id')
        )->delete();
        Schema::table('agency_plans', function (Blueprint $table): void {
            $table->dropColumn('audience');
        });
    }
};
