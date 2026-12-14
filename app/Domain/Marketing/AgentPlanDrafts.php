<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Support\Brand;

/**
 * The vision's agent plans (Sprint 35.7): Essentials ($275 a month), Growth ($495) and Bespoke
 * (price on application). Added switched off, so HQ checks the wording and prices in Admin →
 * Pricing before they show anywhere. Plans that already exist are left alone.
 */
class AgentPlanDrafts
{
    public const DRAFTS = [
        ['slug' => 'essentials', 'name' => 'Essentials', 'monthly' => 27500, 'summary' => 'For an agent going out on their own.',
            'features' => ['Your own agent website', 'Listings on {brand}', 'CRM and pipeline'], 'poa' => false],
        ['slug' => 'growth', 'name' => 'Growth', 'monthly' => 49500, 'summary' => 'For an agent building a business.',
            'features' => ['Everything in Essentials', 'Campaigns and newsletters', 'Paid ads from your back office'], 'poa' => false],
        ['slug' => 'bespoke', 'name' => 'Bespoke', 'monthly' => 0, 'summary' => 'Set up around your business. Book a call to plan it.',
            'features' => ['Everything in Growth', 'Set up around how you work', 'A call to plan it with you'], 'poa' => true],
    ];

    /** Returns how many drafts were added. */
    public function add(): int
    {
        $sort = (int) AgencyPlan::query()->max('sort_order');
        $added = 0;
        foreach (self::DRAFTS as $d) {
            if (AgencyPlan::query()->where('slug', $d['slug'])->exists()) {
                continue;
            }
            AgencyPlan::query()->create([
                'slug' => $d['slug'], 'name' => $d['name'], 'summary' => $d['summary'], 'monthly_price_cents' => $d['monthly'], 'yearly_price_cents' => $d['monthly'] * 10,
                'trial_days' => 14, 'max_offices' => 1, 'max_members' => 1, 'features' => Brand::deep($d['features']), 'highlighted' => false,
                'sort_order' => $sort + ++$added, 'active' => false, 'pricing_model' => AgencyPlan::FLAT, 'price_on_application' => $d['poa'],
            ]);
        }

        return $added;
    }
}
