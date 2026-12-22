<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Settings\Settings;

/**
 * Pricing by agency and agent (Sprint 37.2, owner 14 December 2026; agency fee $100 from Sprint 53.5, owner
 * 22 December 2026): every plan is $100 a month for the agency plus a price for each agent (Starter $99, Pro $149, Network $249), in AUD
 * before GST (Sprint 38.4: GST at HQ's rate is added when agencies pay). Uses the "per agency" model with no agents included; Admin → Pricing keeps every
 * number editable. Features differ by plan through the per-plan tool switches (Admin → Agent tools).
 */
class AgentPricing
{
    public const AGENCY_MONTHLY_CENTS = 10000;

    /** slug => [per-agent monthly cents, max offices, summary, card features, tools off by default] */
    public const PLANS = [
        'starter' => [9900, 1, 'Everything to list, sell and run a small agency.', [
            'Auto-publish to socialrealestate.ai, plus realestate.com.au and Domain',
            'A website for the agency and every agent, on a sub-domain',
            'Contacts, pipeline and who to call today',
            'AI listing studio and online listing authority',
            'Enquiries, inspections, offers and vendor reports',
            'Your own private-sale packages, paid to you',
        ], ['plans', 'newsletters', 'goals', 'briefs', 'ads']],
        'pro' => [14900, 3, 'Automations, marketing and AI for a growing team.', [
            'Everything in Starter',
            'Follow-up plans and newsletters',
            'Paid ads for listings and agents',
            'Goals, scorecards and AI lead briefs',
            'An AI phone line for each listing',
            'Your own domain and the template editor',
            'Up to 3 offices',
        ], []],
        'network' => [24900, null, 'For groups, franchises and networks.', [
            'Everything in Pro',
            'Unlimited offices, each with its own brand kit',
            'Networks, referrals and shared project stock',
            'Priority support',
        ], []],
    ];

    public function __construct(private readonly Settings $settings) {}

    /** Applies the prices to the plans that exist; HQ's own tool switches are kept. Returns plans updated. */
    public function apply(): int
    {
        $n = 0;
        foreach (self::PLANS as $slug => [$perAgent, $offices, $summary, $features]) {
            $plan = AgencyPlan::query()->where('slug', $slug)->first();
            if ($plan === null) {
                continue;
            }
            $plan->forceFill([
                'pricing_model' => AgencyPlan::PER_AGENCY, 'monthly_price_cents' => self::AGENCY_MONTHLY_CENTS, 'yearly_price_cents' => self::AGENCY_MONTHLY_CENTS * 10,
                'included_agents' => 0, 'extra_agent_monthly_cents' => $perAgent, 'extra_agent_yearly_cents' => $perAgent * 10,
                'max_offices' => $offices, 'max_members' => null, 'summary' => $summary, 'features' => $features, 'price_on_application' => false,
            ])->save();
            $n++;
        }
        if ($n > 0 && (array) $this->settings->get('agent_tools.off_by_plan', []) === []) {
            $this->settings->set('agent_tools.off_by_plan', array_map(fn (array $p) => $p[4], self::PLANS));
        }

        return $n;
    }
}
