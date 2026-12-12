<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Messaging\MessageUsage;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Verification\IdCheckUsage;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The agency's SoldSolo subscription: plan, trial, card, plan changes, cancelling and invoices. Principals only. */
class BillingController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly AgencyBilling $billing) {}

    public function show(Request $request, PlanLimits $limits): Response
    {
        $agency = $this->agency()->load('subscription.plan');
        $subscription = $agency->subscription;

        $invoices = Invoice::query()
            ->whereHas('order', fn ($q) => $q->where('agency_id', $agency->id)->where('kind', OrderKind::Subscription))
            ->latest('issued_at')
            ->limit(24)
            ->get()
            ->map(fn (Invoice $i) => [
                'id' => $i->public_id,
                'number' => $i->number,
                'title' => $i->type->title(),
                'total_cents' => $i->total_cents,
                'issued_at' => $i->issued_at->toIso8601String(),
            ])->values();

        return Inertia::render('areas/agency/billing', [
            'subscription' => $subscription === null ? null : [
                'plan' => $subscription->plan->slug,
                'plan_name' => $subscription->plan->name,
                'interval' => $subscription->interval->value,
                'price_cents' => $subscription->priceCents(),
                'status' => $subscription->status->value,
                'status_label' => $subscription->status->label(),
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'trial_days_left' => $subscription->trialDaysLeft(),
                'current_period_ends_at' => $subscription->current_period_ends_at?->toIso8601String(),
                'cancel_at_period_end' => $subscription->cancel_at_period_end,
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                'has_card' => $subscription->hasCard(),
            ],
            'plans' => AgencyPlan::query()->active()->ordered()->get()->map->toPublicArray()->values(),
            'usage' => [
                'members' => $limits->members($agency),
                'offices' => $agency->offices()->count(),
            ],
            'invoices' => $invoices,
            'messages' => [
                ...app(MessageUsage::class)->summary($agency),
                'prices' => (array) app(Settings::class)->get('messaging.overage_cents', []),
            ],
            'id_checks' => app(IdCheckUsage::class)->summary($agency),
            'returned' => $request->query('checkout'),
        ]);
    }

    public function checkout(): HttpResponse
    {
        return Leave::to($this->billing->checkout(
            $this->agency(),
            url('/agency/billing?checkout=done'),
            url('/agency/billing?checkout=cancelled'),
        ));
    }

    public function portal(): HttpResponse
    {
        return Leave::to($this->billing->portal($this->agency(), url('/agency/billing')));
    }

    public function changePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', Rule::exists('agency_plans', 'slug')->where('active', true)],
            'interval' => ['required', Rule::enum(BillingInterval::class)],
        ]);

        $this->billing->changePlan(
            $this->agency()->load('subscription.plan'),
            AgencyPlan::query()->where('slug', $data['plan'])->firstOrFail(),
            BillingInterval::from($data['interval']),
            $this->user($request),
        );

        return back()->with('status', 'plan-changed');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->billing->cancel($this->agency(), $this->user($request));

        return back()->with('status', 'subscription-cancelled');
    }

    public function resume(Request $request): RedirectResponse
    {
        $this->billing->resume($this->agency(), $this->user($request));

        return back()->with('status', 'subscription-resumed');
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);

        return $agency;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
