<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Seats\AgentSeats;
use App\Domain\Agency\Seats\AgentSeatSubscription;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** "My plan" for an agent: their plan, who pays, and their card when they pay (Sprint 51.5). */
class AgentPlanController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly AgentSeats $seats) {}

    public function show(Request $request): Response
    {
        [$agency, $user] = $this->context($request);
        $membership = AgencyMembership::query()->where('agency_id', $agency->id)->where('user_id', $user->id)->firstOrFail();
        $plan = $this->seats->planFor($agency->id, $user->id);
        $subscription = $agency->subscription;
        $seat = AgentSeatSubscription::query()->where('agency_id', $agency->id)->where('user_id', $user->id)->first();
        $year = $subscription?->interval === BillingInterval::Year;

        return Inertia::render('areas/agent/my-plan', [
            'agency' => $agency->name,
            'plan' => $plan === null ? null : [
                'name' => $plan->name,
                'summary' => $plan->summary,
                'features' => array_values((array) $plan->features),
                'price_cents' => $year ? $plan->extra_agent_yearly_cents : $plan->extra_agent_monthly_cents,
            ],
            'interval' => $subscription !== null ? $subscription->interval->value : 'month',
            'paidBy' => $membership->paid_by,
            'status' => $seat?->status,
            'trialEnds' => $subscription?->status === SubscriptionStatus::Trialing ? $subscription->trial_ends_at?->timezone('Australia/Sydney')->format('j F Y') : null,
            'paused' => $this->seats->unpaid($agency->id, $user->id),
        ]);
    }

    public function checkout(Request $request): HttpResponse
    {
        [$agency, $user] = $this->context($request);
        $url = $this->seats->checkout($agency, $user, route('agent.my-plan').'?card=added', route('agent.my-plan'));

        return Inertia::location($url);
    }

    public function card(Request $request): HttpResponse|RedirectResponse
    {
        [$agency, $user] = $this->context($request);
        $seat = AgentSeatSubscription::query()->where('agency_id', $agency->id)->where('user_id', $user->id)->whereNotNull('stripe_customer_id')->first();
        if ($seat === null) {
            return back()->with('error', 'There is no card to change yet.');
        }

        return Inertia::location($this->seats->portal($seat, route('agent.my-plan')));
    }

    /** @return array{0: Agency, 1: User} */
    private function context(Request $request): array
    {
        $agency = $this->current->get();
        $user = $request->user();
        abort_unless($agency !== null && $user instanceof User, 403);

        return [$agency, $user];
    }
}
