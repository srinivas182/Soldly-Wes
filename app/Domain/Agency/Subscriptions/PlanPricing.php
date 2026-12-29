<?php

namespace App\Domain\Agency\Subscriptions;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Billing\Gst;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Network\Models\AgentSite;

/**
 * What a website tier costs (Sprint 30.1).
 *
 * - flat: one price for the agency, as before.
 * - per_agent: the plan price for each billed agent (at least one).
 * - per_agency: the plan price includes some agents; each extra agent costs the extra-agent price.
 * - SRE feed: added when the agency sends its listings to socialrealestate.ai; per billed agent on
 *   a per-agent plan, otherwise once for the agency.
 *
 * A billed agent is an active principal or agent whose agent website is switched on. Admins,
 * assistants, invited and suspended members are free. The same sums run in the browser
 * (resources/js/lib/plan-pricing.ts) for the calculators; tests keep the two in step.
 */
class PlanPricing
{
    public const BASE = 'base';

    public const EXTRA_AGENT = 'extra_agent';

    public const SRE_FEED = 'sre_feed';

    /** The agents an agency is billed for. */
    public function billableAgents(Agency|int $agency): int
    {
        $agencyId = $agency instanceof Agency ? $agency->id : $agency;

        $published = AgentSite::query()->where('agency_id', $agencyId)->where('published', true)->select('user_id');

        return AgencyMembership::query()
            ->where('agency_id', $agencyId)
            ->where('status', MembershipStatus::Active->value)
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])
            ->whereIn('user_id', $published)
            ->where('paid_by', AgencyMembership::PAID_BY_AGENCY) // agents who pay for themselves are not on the agency's bill (Sprint 51.5)
            ->count();
    }

    /**
     * Whether agents can each have their own plan (Sprint 51.5): on the "agency fee plus a price per agent" plans.
     */
    public static function perAgentPlans(?AgencyPlan $plan): bool
    {
        return $plan !== null && $plan->pricing_model === AgencyPlan::PER_AGENCY && $plan->included_agents === 0;
    }

    /**
     * The agents the agency pays for, counted by their plan (Sprint 51.5): plan id => agents.
     *
     * @return array<int, int>
     */
    public function agencyPaidByPlan(Agency $agency, AgencyPlan $agencyPlan): array
    {
        $published = AgentSite::query()->where('agency_id', $agency->id)->where('published', true)->select('user_id');

        $counts = [];
        AgencyMembership::query()->where('agency_id', $agency->id)->where('status', MembershipStatus::Active->value)
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->whereIn('user_id', $published)
            ->where('paid_by', AgencyMembership::PAID_BY_AGENCY)->get(['agent_plan_id'])
            ->each(function (AgencyMembership $m) use (&$counts, $agencyPlan): void {
                $id = self::perAgentPlans($agencyPlan) && $m->agent_plan_id !== null ? $m->agent_plan_id : $agencyPlan->id;
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            });

        return $counts;
    }

    /**
     * The agency's bill with each agent at their own plan's price (Sprint 51.5). The same as quote() when
     * every agent is on the agency's plan.
     *
     * @return array{lines: list<array{component: string, label: string, quantity: int, unit_cents: int, total_cents: int}>, subtotal_cents: int, gst_cents: int, gst_percent: float, total_cents: int, agents: int}
     */
    public function quoteFor(Agency $agency, AgencyPlan $plan, BillingInterval $interval, bool $sreFeed): array
    {
        $byPlan = $this->agencyPaidByPlan($agency, $plan);
        $quote = $this->quote($plan, $interval, $byPlan[$plan->id] ?? 0, $sreFeed);
        if (! self::perAgentPlans($plan) || count(array_diff_key($byPlan, [$plan->id => 0])) === 0) {
            return [...$quote, 'agents' => array_sum($byPlan)];
        }

        $year = $interval === BillingInterval::Year;
        foreach (AgencyPlan::query()->whereIn('id', array_keys(array_diff_key($byPlan, [$plan->id => 0])))->ordered()->get() as $other) {
            $unit = $year ? $other->extra_agent_yearly_cents : $other->extra_agent_monthly_cents;
            $quote['lines'][] = $this->line(self::agentsComponent($other), "{$other->name} agents", $byPlan[$other->id], $unit);
        }
        $quote['subtotal_cents'] = array_sum(array_column($quote['lines'], 'total_cents'));
        $quote['gst_cents'] = array_sum(array_map(fn (array $l) => Gst::on($l['unit_cents']) * $l['quantity'], $quote['lines']));
        $quote['total_cents'] = $quote['subtotal_cents'] + $quote['gst_cents'];
        $quote['agents'] = array_sum($byPlan);

        return $quote;
    }

    /**
     * Stripe items for the agency today, with a line for each other plan its agents are on (Sprint 51.5).
     *
     * @return array<string, int>
     */
    public function quantitiesFor(Agency $agency, AgencyPlan $plan, bool $sreFeed): array
    {
        $byPlan = $this->agencyPaidByPlan($agency, $plan);
        $quantities = $this->quantities($plan, self::perAgentPlans($plan) ? ($byPlan[$plan->id] ?? 0) : array_sum($byPlan), $sreFeed);
        if (! self::perAgentPlans($plan)) {
            return $quantities;
        }
        foreach (AgencyPlan::query()->forAgencies()->where('id', '!=', $plan->id)->orderBy('id')->get() as $other) { // agents in an agency are on agency plans
            $quantities[self::agentsComponent($other)] = $byPlan[$other->id] ?? 0;
        }

        return $quantities;
    }

    /** The Stripe item for the agency's agents on another plan, e.g. "agents:network" (Sprint 51.5). */
    public static function agentsComponent(AgencyPlan $plan): string
    {
        return 'agents:'.$plan->slug;
    }

    /**
     * Each part of the price, and the total, for one billing period.
     *
     * Prices are without GST; GST at HQ's rate is added on each line, as Stripe charges it (Sprint 38.4).
     *
     * @return array{lines: list<array{component: string, label: string, quantity: int, unit_cents: int, total_cents: int}>, subtotal_cents: int, gst_cents: int, gst_percent: float, total_cents: int, agents: int}
     */
    public function quote(AgencyPlan $plan, BillingInterval $interval, int $agents, bool $sreFeed): array
    {
        $agents = max(0, $agents);
        $year = $interval === BillingInterval::Year;
        $base = $year ? $plan->yearly_price_cents : $plan->monthly_price_cents;
        $lines = [];

        if ($plan->pricing_model === AgencyPlan::PER_AGENT) {
            $billed = max(1, $agents);
            $lines[] = $this->line(self::BASE, "{$plan->name} website, per agent", $billed, $base);
        } else {
            $lines[] = $this->line(self::BASE, $plan->pricing_model === AgencyPlan::PER_AGENCY && $plan->included_agents === 0
                ? "{$plan->name}: agency fee" // Sprint 37.2: agency fee plus a price per agent
                : ($plan->pricing_model === AgencyPlan::PER_AGENCY && $plan->included_agents !== null
                ? "{$plan->name} website, ".$this->agentsLabel($plan->included_agents).' included'
                : "{$plan->name} website"), 1, $base);
        }

        $extra = $this->extraAgents($plan, $agents);
        $extraCents = $year ? $plan->extra_agent_yearly_cents : $plan->extra_agent_monthly_cents;
        if ($extra > 0 && $extraCents > 0) {
            $lines[] = $this->line(self::EXTRA_AGENT, $plan->included_agents === 0 ? 'Agents' : 'Extra agents', $extra, $extraCents);
        }

        $sre = $year ? $plan->sre_feed_yearly_cents : $plan->sre_feed_monthly_cents;
        if ($sreFeed && $sre > 0) {
            $lines[] = $plan->pricing_model === AgencyPlan::PER_AGENT
                ? $this->line(self::SRE_FEED, 'socialrealestate.ai feed, per agent', max(1, $agents), $sre)
                : $this->line(self::SRE_FEED, 'socialrealestate.ai feed', 1, $sre);
        }

        $subtotal = array_sum(array_column($lines, 'total_cents'));
        $gst = array_sum(array_map(fn (array $l) => Gst::on($l['unit_cents']) * $l['quantity'], $lines));

        return [
            'lines' => $lines,
            'subtotal_cents' => $subtotal,
            'gst_cents' => $gst,
            'gst_percent' => Gst::charged() ? Gst::percent() : 0.0,
            'total_cents' => $subtotal + $gst,
            'agents' => $agents,
        ];
    }

    /**
     * How many of each Stripe item the agency should have.
     *
     * @return array<string, int>
     */
    public function quantities(AgencyPlan $plan, int $agents, bool $sreFeed): array
    {
        $agents = max(0, $agents);
        $quantities = [self::BASE => $plan->pricing_model === AgencyPlan::PER_AGENT ? max(1, $agents) : 1];
        $quantities[self::EXTRA_AGENT] = ($plan->extra_agent_monthly_cents > 0 || $plan->extra_agent_yearly_cents > 0) ? $this->extraAgents($plan, $agents) : 0;
        $quantities[self::SRE_FEED] = $sreFeed && ($plan->sre_feed_monthly_cents > 0 || $plan->sre_feed_yearly_cents > 0)
            ? ($plan->pricing_model === AgencyPlan::PER_AGENT ? max(1, $agents) : 1)
            : 0;

        return $quantities;
    }

    private function extraAgents(AgencyPlan $plan, int $agents): int
    {
        if ($plan->pricing_model !== AgencyPlan::PER_AGENCY || $plan->included_agents === null) {
            return 0;
        }

        return max(0, $agents - $plan->included_agents);
    }

    /**
     * @return array{component: string, label: string, quantity: int, unit_cents: int, total_cents: int}
     */
    private function line(string $component, string $label, int $quantity, int $unit): array
    {
        return ['component' => $component, 'label' => $label, 'quantity' => $quantity, 'unit_cents' => $unit, 'total_cents' => $quantity * $unit];
    }

    private function agentsLabel(int $n): string
    {
        return $n === 1 ? '1 agent' : "{$n} agents";
    }
}
