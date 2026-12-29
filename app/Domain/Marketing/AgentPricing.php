<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Settings\Settings;
use App\Support\Brand;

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
        'starter' => [9900, 1, 'Everything you need to launch and run your own agency.', [
            'Seller leads from home owners near you',
            'One-click publishing to realestate.com.au, Domain and socialrealestate.ai',
            'Agency and agent websites on a :brand web address',
            'Contacts, seller pipeline and a daily call list',
            'AI listing studio and online agency agreements',
            'Enquiries, inspections, offers and vendor reports',
        ], ['plans', 'newsletters', 'goals', 'briefs', 'ads']],
        'pro' => [14900, 3, 'More automation, marketing and AI to help your team grow.', [
            'Everything in Starter',
            'Follow-up plans and newsletters',
            'Create and run paid ads (ad spend not included)',
            'Team goals, scorecards and AI lead summaries',
            'An AI phone line for each listing',
            'Use your own domain name',
            'Up to 3 offices',
        ], []],
        'network' => [24900, null, 'For groups and franchises managing multiple offices.', [
            'Everything in Pro',
            'Unlimited offices, each with its own brand kit',
            'Share referrals and project listings across your network',
            'Priority support',
        ], []],
    ];

    /** Wording before Sprint 65.1 (owner, 28 Dec 2026), so plans HQ never edited can be updated: old => new. */
    public const RENAMED = [
        'Auto-publish to socialrealestate.ai, plus realestate.com.au and Domain' => 'One-click publishing to realestate.com.au, Domain and socialrealestate.ai',
        'A website for the agency and every agent, on a sub-domain' => 'Agency and agent websites on a :brand web address',
        'AI listing studio and online listing authority' => 'AI listing studio and online agency agreements',
        'Your own private-sale packages, paid to you' => 'Seller leads from home owners near you', // Sprint 69.4
        'Your own sales packages for every type of seller' => 'Seller leads from home owners near you', // Sprint 69.4
        'Paid ads for listings and agents' => 'Create and run paid ads (ad spend not included)',
        'Goals, scorecards and AI lead briefs' => 'Team goals, scorecards and AI lead summaries',
        'Your own domain and the template editor' => 'Use your own domain name',
        'Use your own domain and customise your website' => 'Use your own domain name',
        'Contacts, pipeline and who to call today' => 'Contacts, seller pipeline and a daily call list',
        'Networks, referrals and shared project stock' => 'Share referrals and project listings across your network',
        'Everything to list, sell and run a small agency.' => 'Everything you need to launch and run your own agency.',
        'Automations, marketing and AI for a growing team.' => 'More automation, marketing and AI to help your team grow.',
        'For groups, franchises and networks.' => 'For groups and franchises managing multiple offices.',
    ];

    /** A feature line with the brand filled in. */
    public static function line(string $text): string
    {
        return str_replace(':brand', Brand::name(), $text);
    }

    /**
     * Updates the wording of each plan to Sprint 65.1's, line by line: only lines still worded as before change,
     * so anything HQ wrote in Admin → Pricing is kept. Packages move to the top of Starter's list. Returns plans changed.
     */
    public function rewordPlans(): int
    {
        $n = 0;
        foreach (AgencyPlan::query()->get() as $plan) {
            $features = array_map(fn ($f) => self::line(self::RENAMED[$f] ?? (string) $f), (array) $plan->features);
            $packages = self::line(self::RENAMED['Your own sales packages for every type of seller']);
            if (in_array($packages, $features, true)) {
                $features = [$packages, ...array_values(array_filter($features, fn ($f) => $f !== $packages))];
            }
            $summary = self::RENAMED[(string) $plan->summary] ?? $plan->summary;
            if ($features !== (array) $plan->features || $summary !== $plan->summary) {
                $plan->forceFill(['features' => $features, 'summary' => $summary])->save();
                $n++;
            }
        }

        return $n;
    }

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
                'max_offices' => $offices, 'max_members' => null, 'summary' => $summary, 'features' => array_map(self::line(...), $features), 'price_on_application' => false,
            ])->save();
            $n++;
        }
        // Only when HQ hasn't chosen for any agency plan yet; the solo plans' own defaults (Sprint 69.1) don't count.
        $off = (array) $this->settings->get('agent_tools.off_by_plan', []);
        if ($n > 0 && array_intersect_key($off, self::PLANS) === []) {
            $this->settings->set('agent_tools.off_by_plan', [...$off, ...array_map(fn (array $p) => $p[4], self::PLANS)]);
        }

        return $n;
    }
}
