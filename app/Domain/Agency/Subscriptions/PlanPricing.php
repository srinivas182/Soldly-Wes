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
            ->count();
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
