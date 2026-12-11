<?php

namespace App\Domain\Agency\Subscriptions;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Notifications\PaymentFailed;
use App\Domain\Agency\Notifications\SubscriptionPaused;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SreDiscounts;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Agency subscriptions to SoldSolo plans, on SoldSolo's own Stripe account (Stripe Billing).
 *
 * Trials need no card. Adding a card during the trial starts a Stripe subscription whose first
 * charge falls on the day the trial ends, so no trial days are lost. Plan changes are prorated;
 * cancelling takes effect at the end of the paid period. A failed payment starts 14 days of
 * grace; after that, and after a trial ends without a card, the subscription is paused: live
 * listings stay live and new ones wait.
 */
class AgencyBilling
{
    public const GRACE_DAYS = 14;

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly StripePlanSync $plans,
        private readonly PlanLimits $limits,
        private readonly Payments $payments,
        private readonly AuditLogger $audit,
    ) {}

    public function startTrial(Agency $agency, AgencyPlan $plan, BillingInterval $interval): AgencySubscription
    {
        return AgencySubscription::query()->create([
            'agency_id' => $agency->id,
            'agency_plan_id' => $plan->id,
            'interval' => $interval,
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->addDays(max(0, $plan->trial_days)),
        ]);
    }

    /**
     * Stripe Checkout (subscription mode) for adding a card and subscribing.
     */
    public function checkout(Agency $agency, string $successUrl, string $cancelUrl): string
    {
        $subscription = $this->subscription($agency);
        if ($subscription->hasCard() && $subscription->status !== SubscriptionStatus::Cancelled) {
            throw ValidationException::withMessages(['plan' => 'You already have a card on file. Use "Manage card" to change it.']);
        }

        $params = [
            'mode' => 'subscription',
            'customer' => $this->customer($agency),
            'client_reference_id' => 'agency:'.$agency->id,
            'line_items' => [['price' => $this->plans->price($subscription->plan, $subscription->interval), 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['agency_id' => (string) $agency->id]],
            'payment_method_types' => ['card'],
            'billing_address_collection' => 'auto',
            // socialrealestate.ai members pay the member price (Sprint 5.2b).
            'discounts' => app(SreDiscounts::class)->checkoutDiscounts($agency),
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ];

        // Stripe needs a trial end at least 48 hours away; with less left, billing starts now.
        if ($subscription->status === SubscriptionStatus::Trialing && $subscription->trial_ends_at !== null && $subscription->trial_ends_at->gt(now()->addHours(48))) {
            $params['subscription_data']['trial_end'] = $subscription->trial_ends_at->getTimestamp();
        }

        $session = $this->stripe->post('/v1/checkout/sessions', $params);

        return (string) $session['url'];
    }

    /** Stripe's hosted page for changing the card and seeing Stripe receipts. */
    public function portal(Agency $agency, string $returnUrl): string
    {
        $session = $this->stripe->post('/v1/billing_portal/sessions', ['customer' => $this->customer($agency), 'return_url' => $returnUrl]);

        return (string) $session['url'];
    }

    /**
     * @throws ValidationException when the agency has more team members or offices than the new plan allows
     */
    public function changePlan(Agency $agency, AgencyPlan $plan, BillingInterval $interval, ?User $by = null): AgencySubscription
    {
        $subscription = $this->subscription($agency);
        if ($subscription->agency_plan_id === $plan->id && $subscription->interval === $interval) {
            return $subscription;
        }

        if (! $this->limits->fits($agency, $plan->max_members, $plan->max_offices)) {
            throw ValidationException::withMessages([
                'plan' => "{$plan->name} includes ".($plan->max_members ?? 'unlimited').' team members and '.($plan->max_offices ?? 'unlimited').' offices. Remove some first, then change plan.',
            ]);
        }

        if ($subscription->hasCard() && $subscription->stripe_item_id !== null && $subscription->status !== SubscriptionStatus::Cancelled) {
            $this->stripe->post('/v1/subscriptions/'.$subscription->stripe_subscription_id, [
                'items' => [['id' => $subscription->stripe_item_id, 'price' => $this->plans->price($plan, $interval)]],
                'proration_behavior' => 'create_prorations',
                'cancel_at_period_end' => 'false',
            ]);
        }

        $old = ['plan' => $subscription->plan->slug, 'interval' => $subscription->interval->value];
        $subscription->forceFill(['agency_plan_id' => $plan->id, 'interval' => $interval, 'cancel_at_period_end' => false])->save();
        $this->audit->log('subscription.plan_changed', $subscription, $old, ['plan' => $plan->slug, 'interval' => $interval->value], $by);

        return $subscription->refresh();
    }

    public function cancel(Agency $agency, ?User $by = null): void
    {
        $subscription = $this->subscription($agency);
        if ($subscription->hasCard()) {
            $this->stripe->post('/v1/subscriptions/'.$subscription->stripe_subscription_id, ['cancel_at_period_end' => 'true']);
        }
        $subscription->forceFill(['cancel_at_period_end' => true])->save();
        $this->audit->log('subscription.cancel_requested', $subscription, [], [], $by);
    }

    public function resume(Agency $agency, ?User $by = null): void
    {
        $subscription = $this->subscription($agency);
        if ($subscription->hasCard()) {
            $this->stripe->post('/v1/subscriptions/'.$subscription->stripe_subscription_id, ['cancel_at_period_end' => 'false']);
        }
        $subscription->forceFill(['cancel_at_period_end' => false])->save();
        $this->audit->log('subscription.resumed', $subscription, [], [], $by);
    }

    /**
     * Mirror a Stripe subscription object (customer.subscription.* webhooks).
     *
     * @param  array<string, mixed>  $object
     */
    public function sync(array $object): void
    {
        $agency = $this->agencyFor($object);
        if ($agency === null) {
            return;
        }

        $subscription = $agency->subscription;
        if ($subscription === null) {
            return;
        }

        // A late event for an old subscription must not overwrite the current one.
        if ($subscription->stripe_subscription_id !== null && $subscription->stripe_subscription_id !== ($object['id'] ?? null)
            && $subscription->status !== SubscriptionStatus::Cancelled) {
            return;
        }

        $item = $object['items']['data'][0] ?? null;
        $item = is_array($item) ? $item : [];
        $priceId = $item['price']['id'] ?? null;
        $found = is_string($priceId) ? $this->plans->fromPrice($priceId) : null;
        $status = SubscriptionStatus::fromStripe((string) ($object['status'] ?? 'canceled'));
        $periodEnd = $object['current_period_end'] ?? ($item['current_period_end'] ?? null);
        $trialEnd = $object['trial_end'] ?? null;

        $attributes = [
            'stripe_subscription_id' => (string) $object['id'],
            'stripe_item_id' => isset($item['id']) ? (string) $item['id'] : $subscription->stripe_item_id,
            'status' => $status,
            'cancel_at_period_end' => (bool) ($object['cancel_at_period_end'] ?? false),
            'current_period_ends_at' => is_numeric($periodEnd) ? Carbon::createFromTimestamp((int) $periodEnd) : $subscription->current_period_ends_at,
            'trial_ends_at' => is_numeric($trialEnd) ? Carbon::createFromTimestamp((int) $trialEnd) : $subscription->trial_ends_at,
        ];

        if ($found !== null) {
            $attributes['agency_plan_id'] = $found[0]->id;
            $attributes['interval'] = $found[1];
        }

        if ($status === SubscriptionStatus::Active && $subscription->converted_at === null) {
            $attributes['converted_at'] = now();
        }
        if ($status === SubscriptionStatus::Cancelled) {
            $attributes['ended_at'] = $subscription->ended_at ?? now();
        }

        if (in_array($status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)) {
            $attributes['grace_ends_at'] = null;
            $attributes['paused_at'] = null;
            $attributes['ended_at'] = null;
        } elseif ($status === SubscriptionStatus::PastDue) {
            $attributes['grace_ends_at'] = $subscription->grace_ends_at ?? now()->addDays(self::GRACE_DAYS);
        }

        $before = $subscription->status;
        $subscription->forceFill($attributes)->save();

        if ($before !== $status) {
            $this->audit->log('subscription.status_changed', $subscription, ['status' => $before->value], ['status' => $status->value]);
        }
    }

    /**
     * A subscription invoice was paid: record it and issue SoldSolo's tax invoice to the agency.
     *
     * @param  array<string, mixed>  $invoice
     */
    public function invoicePaid(array $invoice): void
    {
        $amount = (int) ($invoice['amount_paid'] ?? 0);
        $agency = $this->agencyFor($invoice);
        if ($agency === null || $amount <= 0 || ! is_string($invoice['id'] ?? null)) {
            return;
        }

        $order = DB::transaction(function () use ($invoice, $agency, $amount): ?Order {
            if (Order::query()->where('stripe_invoice_id', $invoice['id'])->lockForUpdate()->exists()) {
                return null;
            }

            $principal = $agency->principals()->first();
            $order = Order::query()->create([
                'kind' => OrderKind::Subscription,
                'agency_id' => $agency->id,
                'user_id' => $principal?->id,
                'buyer_name' => $agency->legal_name ?? $agency->name,
                'buyer_email' => $agency->email ?? $principal->email ?? (string) ($invoice['customer_email'] ?? ''),
                'buyer_abn' => $agency->abn,
                'subtotal_cents' => (int) ($invoice['subtotal'] ?? $amount),
                'discount_cents' => max(0, (int) ($invoice['subtotal'] ?? $amount) - $amount),
                'total_cents' => $amount,
                'gst_cents' => Gst::includedIn($amount, (bool) config('soldly.legal.gst_registered')),
                'stripe_invoice_id' => $invoice['id'],
            ]);

            $lines = $invoice['lines']['data'] ?? [];
            foreach (is_array($lines) ? $lines : [] as $line) {
                if (! is_array($line)) {
                    continue;
                }
                $order->items()->create([
                    'description' => (string) ($line['description'] ?? 'SoldSolo subscription'),
                    'quantity' => 1,
                    'unit_price_cents' => (int) ($line['amount'] ?? 0),
                    'total_cents' => (int) ($line['amount'] ?? 0),
                ]);
            }
            if ($order->items()->doesntExist()) {
                $order->items()->create(['description' => 'SoldSolo subscription', 'quantity' => 1, 'unit_price_cents' => $order->subtotal_cents, 'total_cents' => $order->subtotal_cents]);
            }

            return $order;
        });

        $intent = $invoice['payment_intent'] ?? null;
        if ($order !== null) {
            $this->payments->markPaid($order, is_string($intent) ? $intent : null, 'card');
        }
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    public function paymentFailed(array $invoice): void
    {
        $agency = $this->agencyFor($invoice);
        $subscription = $agency?->subscription;
        if ($agency === null || $subscription === null || $subscription->status === SubscriptionStatus::Paused) {
            return;
        }

        $first = $subscription->grace_ends_at === null;
        $subscription->forceFill([
            'status' => SubscriptionStatus::PastDue,
            'grace_ends_at' => $subscription->grace_ends_at ?? now()->addDays(self::GRACE_DAYS),
        ])->save();

        if ($first) {
            Notification::send($agency->principals(), new PaymentFailed($subscription->grace_ends_at ?? now()->addDays(self::GRACE_DAYS)));
        }
    }

    /**
     * Daily: pause trials that ended without a card, and subscriptions whose grace ran out.
     *
     * @return int how many were paused or cancelled
     */
    public function enforce(): int
    {
        $count = 0;

        $endedTrials = AgencySubscription::query()
            ->where('status', SubscriptionStatus::Trialing)
            ->whereNull('stripe_subscription_id')
            ->where('trial_ends_at', '<=', now())
            ->with('agency')
            ->get();
        foreach ($endedTrials as $subscription) {
            $cancelled = $subscription->cancel_at_period_end;
            $subscription->forceFill([
                'status' => $cancelled ? SubscriptionStatus::Cancelled : SubscriptionStatus::Paused,
                'paused_at' => now(),
                'ended_at' => $cancelled ? now() : null,
            ])->save();
            $this->audit->log($cancelled ? 'subscription.cancelled' : 'subscription.paused', $subscription, [], ['reason' => 'trial_ended']);
            if (! $cancelled) {
                Notification::send($subscription->agency->principals(), new SubscriptionPaused(afterTrial: true));
            }
            $count++;
        }

        $graceOver = AgencySubscription::query()
            ->where('status', SubscriptionStatus::PastDue)
            ->where('grace_ends_at', '<=', now())
            ->with('agency')
            ->get();
        foreach ($graceOver as $subscription) {
            $subscription->forceFill(['status' => SubscriptionStatus::Paused, 'paused_at' => now()])->save();
            $this->audit->log('subscription.paused', $subscription, [], ['reason' => 'payment_failed']);
            Notification::send($subscription->agency->principals(), new SubscriptionPaused(afterTrial: false));
            $count++;
        }

        return $count;
    }

    private function subscription(Agency $agency): AgencySubscription
    {
        $subscription = $agency->subscription()->with('plan')->first();
        if ($subscription === null) {
            throw ValidationException::withMessages(['plan' => 'This agency is not on a SoldSolo plan. Please contact us.']);
        }

        return $subscription;
    }

    private function customer(Agency $agency): string
    {
        if ($agency->stripe_customer_id !== null) {
            return $agency->stripe_customer_id;
        }

        $principal = $agency->principals()->first();
        $customer = $this->stripe->post('/v1/customers', [
            'name' => $agency->legal_name ?? $agency->name,
            'email' => $agency->email ?? $principal?->email,
            'metadata' => ['agency_id' => (string) $agency->id],
            'preferred_locales' => ['en-AU'],
        ], idempotencyKey: 'soldly-agency-customer-'.$agency->id);

        $agency->forceFill(['stripe_customer_id' => (string) $customer['id']])->save();

        return (string) $customer['id'];
    }

    /**
     * The agency a Stripe subscription or invoice belongs to: by customer id, then metadata.
     *
     * @param  array<string, mixed>  $object
     */
    private function agencyFor(array $object): ?Agency
    {
        $customer = $object['customer'] ?? null;
        if (is_string($customer)) {
            $agency = Agency::query()->where('stripe_customer_id', $customer)->first();
            if ($agency !== null) {
                return $agency;
            }
        }

        $metadata = $object['metadata'] ?? ($object['subscription_details']['metadata'] ?? ($object['parent']['subscription_details']['metadata'] ?? []));
        $id = is_array($metadata) ? ($metadata['agency_id'] ?? null) : null;

        return is_numeric($id) ? Agency::query()->find((int) $id) : null;
    }
}
