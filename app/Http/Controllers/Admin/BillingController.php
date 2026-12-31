<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\BillingMetrics;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Payments;
use App\Domain\Billing\RefundPolicy;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Super admin: subscriptions, trials, failed payments, payments and refunds. */
class BillingController extends Controller
{
    private const VIEWS = ['subscriptions', 'payments', 'refunds'];

    public function index(Request $request, BillingMetrics $metrics, RefundPolicy $policy): Response
    {
        $view = in_array($request->query('view'), self::VIEWS, true) ? (string) $request->query('view') : 'subscriptions';
        $filter = is_string($request->query('filter')) ? $request->query('filter') : null;
        $search = trim((string) $request->query('q', ''));
        // Case-insensitive on every database, with LIKE wildcards in the search treated literally.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

        $rows = match ($view) {
            'subscriptions' => AgencySubscription::query()
                ->with(['agency', 'plan'])
                ->when($filter !== null, fn ($q) => $q->where('status', $filter))
                ->when($search !== '', fn ($q) => $q->whereHas('agency', fn ($a) => $a->whereRaw('lower(name) like ? escape \'!\'', [$like])))
                ->latest()
                ->paginate(30)->withQueryString()
                ->through(fn (AgencySubscription $s) => [
                    'id' => $s->id,
                    'agency' => $s->agency->name,
                    'agency_id' => $s->agency_id,
                    'plan' => $s->plan->name,
                    'interval' => $s->interval->value,
                    'status' => $s->status->value,
                    'status_label' => $s->status->label(),
                    'monthly_cents' => $s->monthlyCents(),
                    'has_card' => $s->hasCard(),
                    'trial_ends_at' => $s->trial_ends_at?->toIso8601String(),
                    'current_period_ends_at' => $s->current_period_ends_at?->toIso8601String(),
                    'grace_ends_at' => $s->grace_ends_at?->toIso8601String(),
                    'cancel_at_period_end' => $s->cancel_at_period_end,
                ]),
            'payments' => Order::query()
                ->with(['agency', 'listing', 'storefront'])
                ->whereNotIn('status', [OrderStatus::Pending, OrderStatus::Cancelled])
                ->when($filter === 'soldly', fn ($q) => $q->whereNull('stripe_account'))
                ->when($filter === 'agencies', fn ($q) => $q->whereNotNull('stripe_account'))
                ->when($filter === 'private', fn ($q) => $q->whereNull('agency_id')->whereIn('kind', [OrderKind::SellerPackage, OrderKind::SuccessFee, OrderKind::ExtraPortals])) // Sprint 69.7; extra portals 71.3
                ->when($filter === 'subscriptions', fn ($q) => $q->where('kind', OrderKind::Subscription))
                ->when($filter === 'refunded', fn ($q) => $q->where('refunded_cents', '>', 0))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(buyer_name) like ? escape \'!\'', [$like])->orWhereRaw('lower(buyer_email) like ? escape \'!\'', [$like])))
                ->latest('paid_at')
                ->paginate(30)->withQueryString()
                ->through(fn (Order $o) => [
                    'id' => $o->public_id,
                    'kind' => $o->kind->value,
                    'status' => $o->status->value,
                    'buyer' => $o->buyer_name,
                    'buyer_email' => $o->buyer_email,
                    'paid_to' => $o->stripe_account === null ? Brand::name() : ($o->agency !== null ? $o->agency->name : 'Agency'),
                    'to_agency' => $o->stripe_account !== null,
                    'listing' => $o->listing?->displayAddress(),
                    'total_cents' => $o->total_cents,
                    'refunded_cents' => $o->refunded_cents,
                    'refundable_cents' => $o->stripe_account === null ? $o->refundableCents() : 0,
                    'within_policy' => $policy->allows($o),
                    'paid_at' => $o->paid_at?->toIso8601String(),
                ]),
            default => Refund::query()
                ->with(['order', 'requester'])
                ->latest()
                ->paginate(30)->withQueryString()
                ->through(fn (Refund $r) => [
                    'id' => $r->id,
                    'order' => $r->order->public_id,
                    'buyer' => $r->order->buyer_name,
                    'amount_cents' => $r->amount_cents,
                    'reason' => $r->reason,
                    'status' => $r->status,
                    'by' => $r->requester->name ?? 'Stripe',
                    'created_at' => $r->created_at?->toIso8601String(),
                ]),
        };

        return Inertia::render('admin/billing', [
            'view' => $view,
            'filter' => $filter,
            'q' => $search,
            'rows' => $rows,
            'metrics' => $metrics->summary(),
        ]);
    }

    /** Refund a payment taken on SoldSolo's own Stripe account. Agencies refund their own sales in Stripe. */
    public function refund(Request $request, string $order, Payments $payments, RefundPolicy $policy): RedirectResponse
    {
        $model = Order::query()->where('public_id', $order)->firstOrFail();
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'override_policy' => ['boolean'],
        ]);

        if ($model->stripe_account !== null) {
            throw ValidationException::withMessages(['amount' => 'This payment went to the agency. The agency refunds it in its own Stripe account.']);
        }
        $cents = isset($data['amount']) ? (int) round((float) $data['amount'] * 100) : null;
        if ($cents !== null && $cents > $model->refundableCents()) {
            throw ValidationException::withMessages(['amount' => 'That is more than is left to refund.']);
        }
        if ($model->kind === OrderKind::SellerPackage && ! $policy->allows($model) && ! $request->boolean('override_policy')) {
            throw ValidationException::withMessages(['override_policy' => 'This is outside the refund policy. Tick the box to refund anyway.']);
        }

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $payments->refund($model, $cents, $data['reason'], $user);

        return back()->with('status', 'refund-sent');
    }
}
