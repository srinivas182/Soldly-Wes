<?php

namespace App\Domain\Billing;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use Illuminate\Support\Carbon;

/**
 * Revenue figures for the platform overview. Amounts are GST inclusive, in cents.
 *
 * - MRR: paying subscriptions (active, or overdue but still in grace), yearly plans spread over
 *   12 months. Trials are shown separately.
 * - Trial conversion: of trials that ended in the last 90 days, the share that became paying.
 * - Churn: paying subscriptions that ended in the last 30 days, against those paying at the start.
 */
class BillingMetrics
{
    /**
     * @return array{mrr_cents: int, paying: int, trial_mrr_cents: int, trialing: int, trial_conversion: float|null, trials_ended: int, churn: float|null, churned: int, seller_revenue_cents: int, subscription_revenue_cents: int, refunds_cents: int}
     */
    public function summary(?Carbon $now = null): array
    {
        $now ??= now();
        $paying = AgencySubscription::query()->with('plan')->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])->get();
        $trialing = AgencySubscription::query()->with('plan')->where('status', SubscriptionStatus::Trialing)->get();

        $trialsEnded = AgencySubscription::query()->whereBetween('trial_ends_at', [$now->copy()->subDays(90), $now])->get();
        $converted = $trialsEnded->filter(fn (AgencySubscription $s) => $s->converted_at !== null)->count();

        $churned = AgencySubscription::query()->whereNotNull('converted_at')->whereBetween('ended_at', [$now->copy()->subDays(30), $now])->count();
        $atStart = $paying->count() + $churned;

        $monthStart = $now->copy()->timezone('Australia/Sydney')->startOfMonth()->utc();
        $settled = [OrderStatus::Paid, OrderStatus::PartlyRefunded, OrderStatus::Refunded];
        // SoldSolo's own revenue: orders paid to SoldSolo's Stripe account (agency storefront sales belong to agencies).
        $revenue = fn (OrderKind $kind): int => (int) Order::query()->where('kind', $kind)->whereNull('stripe_account')->whereIn('status', $settled)->where('paid_at', '>=', $monthStart)->sum('total_cents');

        return [
            'mrr_cents' => $paying->sum(fn (AgencySubscription $s) => $s->monthlyCents()),
            'paying' => $paying->count(),
            'trial_mrr_cents' => $trialing->sum(fn (AgencySubscription $s) => $s->monthlyCents()),
            'trialing' => $trialing->count(),
            'trial_conversion' => $trialsEnded->isEmpty() ? null : round($converted / $trialsEnded->count(), 3),
            'trials_ended' => $trialsEnded->count(),
            'churn' => $atStart === 0 ? null : round($churned / $atStart, 3),
            'churned' => $churned,
            'seller_revenue_cents' => $revenue(OrderKind::SellerPackage),
            'subscription_revenue_cents' => $revenue(OrderKind::Subscription),
            'refunds_cents' => (int) Refund::query()->where('status', 'succeeded')->where('created_at', '>=', $monthStart)
                ->whereHas('order', fn ($q) => $q->whereNull('stripe_account'))->sum('amount_cents'),
        ];
    }
}
