<?php

namespace Database\Seeders;

use App\Domain\Marketing\Models\AgencyPlan;
use Illuminate\Database\Seeder;

/**
 * Proposed default agency plans (Sprint 1 spec), GST inclusive, priced against Mantis
 * ($175 Standard, $245 Premium). Yearly is 10 months' price. Editable by the super admin;
 * existing plans are left alone so admin edits survive re-seeding.
 */
class AgencyPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'slug' => 'starter',
                'name' => 'Starter',
                'summary' => 'One office getting started',
                'monthly_price_cents' => 14900,
                'max_offices' => 1,
                'max_members' => 5,
                'features' => [
                    '1 office, up to 5 team members',
                    'Unlimited sellers and listings',
                    'Branded storefront on a SoldSolo address',
                    'Your own seller packages, paid to you',
                    'realestate.com.au and Domain publishing',
                    'Price estimate and buyer matching',
                ],
                'highlighted' => false,
                'sort_order' => 10,
            ],
            [
                'slug' => 'pro',
                'name' => 'Pro',
                'summary' => 'Growing agencies',
                'monthly_price_cents' => 22900,
                'max_offices' => 3,
                'max_members' => 20,
                'features' => [
                    'Everything in Starter',
                    'Up to 3 offices, 20 team members',
                    'Storefront on your own domain',
                    'AI Listing Studio and brand templates',
                    'Offers room and QR inspection check-in',
                    'Weekly vendor reports',
                ],
                'highlighted' => true,
                'sort_order' => 20,
            ],
            [
                'slug' => 'network',
                'name' => 'Network',
                'summary' => 'Groups and franchises',
                'monthly_price_cents' => 39900,
                'max_offices' => null,
                'max_members' => null,
                'features' => [
                    'Everything in Pro',
                    'Unlimited offices and team',
                    'Feed API and website widgets',
                    'CRM sync (Rex, VaultRE, AgentBox)',
                    'Group reporting',
                    'Priority support',
                ],
                'highlighted' => false,
                'sort_order' => 30,
            ],
        ];

        foreach ($plans as $plan) {
            $plan['yearly_price_cents'] = $plan['monthly_price_cents'] * 10;
            $plan['trial_days'] = 14;
            AgencyPlan::query()->firstOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
