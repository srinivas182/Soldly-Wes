<?php

namespace App\Domain\Agency\Seats;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\Agency\Subscriptions\StripePlanSync;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Each agent's plan, and who pays for it (Sprint 51.5, owner 21 Dec 2026: "Agency chooses who pays").
 *
 * - The agency pays a small fee for the office. Each agent is on the plan that suits them (Starter, Pro or
 *   Network); the agent's tools follow their own plan.
 * - For each agent the principal chooses who pays: the agency (a line on the agency's bill) or the agent (their
 *   own card, their own subscription). During the agency's free trial no one pays.
 * - An agent who should pay and hasn't, once the trial is over, keeps their logins and listings but their plan's
 *   tools are paused until they add a card.
 */
class AgentSeats
{
    public function __construct(
        private readonly AgencyBilling $billing,
        private readonly StripePlanSync $plans,
        private readonly StripeClient $stripe,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Plans an agent can be on, when the agency's plan prices agents one by one.
     *
     * @return Collection<int, AgencyPlan>
     */
    public function plans(?AgencyPlan $agencyPlan): Collection
    {
        if (! PlanPricing::perAgentPlans($agencyPlan)) {
            return collect();
        }

        return AgencyPlan::query()->forAgencies()->purchasable()->ordered()->get()->filter(fn (AgencyPlan $p) => PlanPricing::perAgentPlans($p))->values();
    }

    /** The plan an agent's tools follow: their own, or the agency's. */
    public function planFor(int $agencyId, ?int $userId): ?AgencyPlan
    {
        $slug = Cache::remember("agent-plan-slug:{$agencyId}:".($userId ?? 0), 60, function () use ($agencyId, $userId): string {
            $agencyPlan = Agency::query()->find($agencyId)?->subscription()->with('plan')->first()?->plan;
            $own = $userId === null ? null : AgencyMembership::query()->where('agency_id', $agencyId)->where('user_id', $userId)->with('agentPlan')->first()?->agentPlan;

            $plan = PlanPricing::perAgentPlans($agencyPlan) && $own !== null ? $own : $agencyPlan;

            return $plan !== null ? (string) $plan->slug : '';
        });

        return $slug === '' ? null : AgencyPlan::query()->where('slug', $slug)->first();
    }

    /** The principal sets an agent's plan and who pays. */
    public function set(Agency $agency, AgencyMembership $member, ?AgencyPlan $plan, string $paidBy, User $by): void
    {
        $agencyPlan = $agency->subscription()->with('plan')->first()?->plan;
        if (! in_array($member->role, [AgencyRole::Principal, AgencyRole::Agent], true) || $member->agency_id !== $agency->id) {
            throw ValidationException::withMessages(['plan' => 'Only agents have a plan.']);
        }
        if ($plan !== null && ! $this->plans($agencyPlan)->contains('id', $plan->id)) {
            throw ValidationException::withMessages(['plan' => 'That plan is not offered for agents.']);
        }
        if (! in_array($paidBy, [AgencyMembership::PAID_BY_AGENCY, AgencyMembership::PAID_BY_AGENT], true)) {
            throw ValidationException::withMessages(['paid_by' => 'Choose who pays.']);
        }

        $old = ['plan' => $member->agentPlan?->slug, 'paid_by' => $member->paid_by];
        $member->forceFill(['agent_plan_id' => $plan?->id, 'paid_by' => $paidBy])->save();
        Cache::forget("agent-plan-slug:{$agency->id}:{$member->user_id}");

        $seat = AgentSeatSubscription::query()->where('agency_id', $agency->id)->where('user_id', $member->user_id)->first();
        if ($paidBy === AgencyMembership::PAID_BY_AGENT) {
            $seat ??= new AgentSeatSubscription(['agency_id' => $agency->id, 'user_id' => $member->user_id, 'status' => 'unpaid']);
            $subscription = $agency->subscription;
            $seat->forceFill(['agency_plan_id' => ($plan ?? $agencyPlan)?->id, 'interval' => $subscription !== null ? $subscription->interval : BillingInterval::Month])->save();
            if ($seat->stripe_subscription_id !== null && $seat->paid()) {
                $this->moveSeat($seat);
            }
        } elseif ($seat !== null) {
            $this->cancelSeat($seat); // the agency pays again: the agent's own subscription ends
        }

        $this->audit->log('agent.plan_set', $member, $old, ['plan' => $plan?->slug, 'paid_by' => $paidBy], $by);
        $this->billing->syncAgents($agency, $by);
    }

    /** An agent who pays for themselves, but hasn't, now the free trial is over: their plan's tools pause. */
    public function unpaid(int $agencyId, ?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        return Cache::remember("agent-seat-unpaid:{$agencyId}:{$userId}", 60, function () use ($agencyId, $userId): bool {
            $paidBy = AgencyMembership::query()->where('agency_id', $agencyId)->where('user_id', $userId)->value('paid_by');
            if ($paidBy !== AgencyMembership::PAID_BY_AGENT) {
                return false;
            }
            $agencyStatus = Agency::query()->find($agencyId)?->subscription?->status;
            if ($agencyStatus === SubscriptionStatus::Trialing) {
                return false;
            }
            $seat = AgentSeatSubscription::query()->where('agency_id', $agencyId)->where('user_id', $userId)->first();

            return $seat === null || ! $seat->paid();
        });
    }

    /** Stripe Checkout for an agent paying for their own plan; billing starts when the agency's trial ends. */
    public function checkout(Agency $agency, User $agent, string $successUrl, string $cancelUrl): string
    {
        $seat = AgentSeatSubscription::query()->where('agency_id', $agency->id)->where('user_id', $agent->id)->with('plan')->first();
        if ($seat === null) {
            throw ValidationException::withMessages(['plan' => 'Your agency pays for your plan.']);
        }
        if ($seat->paid()) {
            throw ValidationException::withMessages(['plan' => 'Your card is already on file. Use "Manage card" to change it.']);
        }

        $customer = $seat->stripe_customer_id ?? (string) $this->stripe->post('/v1/customers', [
            'email' => $agent->email,
            'name' => $agent->name,
            'metadata' => ['agent_seat_id' => (string) $seat->id, 'agency_id' => (string) $agency->id],
        ], idempotencyKey: 'soldly-agent-seat-customer-'.$seat->id)['id'];
        $seat->forceFill(['stripe_customer_id' => $customer])->save();

        $params = [
            'mode' => 'subscription',
            'customer' => $customer,
            'client_reference_id' => 'agent-seat:'.$seat->id,
            'line_items' => [['price' => $this->plans->componentPrice($seat->plan, PlanPricing::EXTRA_AGENT, $seat->interval), 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['agent_seat_id' => (string) $seat->id]],
            'payment_method_types' => ['card'],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ];
        $trial = $agency->subscription;
        if ($trial?->status === SubscriptionStatus::Trialing && $trial->trial_ends_at !== null && $trial->trial_ends_at->gt(now()->addHours(48))) {
            $params['subscription_data']['trial_end'] = $trial->trial_ends_at->getTimestamp();
        }

        return (string) $this->stripe->post('/v1/checkout/sessions', $params)['url'];
    }

    /** Stripe's page for the agent to change their card. */
    public function portal(AgentSeatSubscription $seat, string $returnUrl): string
    {
        return (string) $this->stripe->post('/v1/billing_portal/sessions', ['customer' => (string) $seat->stripe_customer_id, 'return_url' => $returnUrl])['url'];
    }

    /**
     * Mirror an agent's own subscription (customer.subscription.* webhooks). Returns false when it isn't one.
     *
     * @param  array<string, mixed>  $object
     */
    public function sync(array $object): bool
    {
        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $id = $metadata['agent_seat_id'] ?? null;
        if (! is_numeric($id)) {
            return false;
        }
        $seat = AgentSeatSubscription::query()->find((int) $id);
        if ($seat === null) {
            return true;
        }
        $status = match ((string) ($object['status'] ?? 'canceled')) {
            'active', 'trialing' => 'active',
            'past_due', 'unpaid' => 'past_due',
            'incomplete' => 'unpaid',
            default => 'cancelled',
        };
        $items = is_array($object['items'] ?? null) && is_array($object['items']['data'] ?? null) ? $object['items']['data'] : [];
        $first = is_array($items[0] ?? null) ? $items[0] : [];
        $periodEnd = $object['current_period_end'] ?? ($first['current_period_end'] ?? null);
        $seat->forceFill([
            'stripe_subscription_id' => (string) ($object['id'] ?? $seat->stripe_subscription_id),
            'status' => $status,
            'current_period_ends_at' => is_numeric($periodEnd) ? Carbon::createFromTimestamp((int) $periodEnd) : $seat->current_period_ends_at,
        ])->save();
        Cache::forget("agent-seat-unpaid:{$seat->agency_id}:{$seat->user_id}");

        return true;
    }

    /**
     * The agents of an agency with their plan, who pays and whether it's paid, for the team and billing pages.
     *
     * @return list<array{membership_id: int, user_id: int, name: string, role: string, plan: string|null, plan_name: string, paid_by: string, status: string|null, billed: bool}>
     */
    public function forAgency(Agency $agency): array
    {
        $agencyPlan = $agency->subscription?->plan;
        $seats = AgentSeatSubscription::query()->where('agency_id', $agency->id)->get()->keyBy('user_id');

        return array_values(AgencyMembership::query()->where('agency_id', $agency->id)->where('status', MembershipStatus::Active->value)
            ->whereIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->with(['user', 'agentPlan'])->orderBy('joined_at')->get()
            ->map(function (AgencyMembership $m) use ($agencyPlan, $seats): array {
                $plan = PlanPricing::perAgentPlans($agencyPlan) && $m->agentPlan !== null ? $m->agentPlan : $agencyPlan;
                $seat = $seats->get($m->user_id);

                return [
                    'membership_id' => $m->id,
                    'user_id' => $m->user_id,
                    'name' => (string) $m->user?->name,
                    'role' => $m->role->label(),
                    'plan' => $plan?->slug,
                    'plan_name' => (string) $plan?->name,
                    'paid_by' => $m->paid_by,
                    'status' => $m->paid_by === AgencyMembership::PAID_BY_AGENT ? ($seat !== null ? $seat->status : 'unpaid') : null,
                    'billed' => true,
                ];
            })->all());
    }

    private function moveSeat(AgentSeatSubscription $seat): void
    {
        $sub = $this->stripe->get('/v1/subscriptions/'.$seat->stripe_subscription_id);
        $items = is_array($sub['items'] ?? null) && is_array($sub['items']['data'] ?? null) ? $sub['items']['data'] : [];
        $itemId = is_array($items[0] ?? null) ? ($items[0]['id'] ?? null) : null;
        if (is_string($itemId)) {
            $this->stripe->post('/v1/subscriptions/'.$seat->stripe_subscription_id, [
                'items' => [['id' => $itemId, 'price' => $this->plans->componentPrice($seat->plan()->firstOrFail(), PlanPricing::EXTRA_AGENT, $seat->interval)]],
                'proration_behavior' => 'create_prorations',
            ]);
        }
    }

    private function cancelSeat(AgentSeatSubscription $seat): void
    {
        if ($seat->stripe_subscription_id !== null && $seat->paid()) {
            $this->stripe->delete('/v1/subscriptions/'.$seat->stripe_subscription_id, []);
        }
        Cache::forget("agent-seat-unpaid:{$seat->agency_id}:{$seat->user_id}");
        $seat->delete();
    }
}
