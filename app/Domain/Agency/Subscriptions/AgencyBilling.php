<?php

namespace App\Domain\Agency\Subscriptions;

use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Notifications\PaymentFailed;
use App\Domain\Agency\Notifications\PricesNowPlusGst;
use App\Domain\Agency\Notifications\SreFeedEnding;
use App\Domain\Agency\Notifications\SubscriptionPaused;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Partners\PartnerCommissions;
use App\Domain\Partners\Partners;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SreDiscounts;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
        private readonly PlanPricing $pricing,
    ) {}

    public function startTrial(Agency $agency, AgencyPlan $plan, BillingInterval $interval): AgencySubscription
    {
        return AgencySubscription::query()->create([
            'agency_id' => $agency->id,
            'agency_plan_id' => $plan->id,
            'interval' => $interval,
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->addDays(max(0, $plan->trial_days)),
            'billed_agents' => $this->pricing->billableAgents($agency),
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

        $plan = $subscription->plan;
        $quantities = $this->pricing->quantitiesFor($agency, $plan, (bool) $agency->sre_feed);
        $lineItems = [['price' => $this->plans->price($plan, $subscription->interval), 'quantity' => $quantities[PlanPricing::BASE]]];
        foreach ($quantities as $component => $quantity) {
            if ($component !== PlanPricing::BASE && $quantity > 0) {
                $lineItems[] = ['price' => $this->componentPrice($plan, $component, $subscription->interval), 'quantity' => $quantity];
            }
        }

        $params = [
            'mode' => 'subscription',
            'customer' => $this->customer($agency),
            'client_reference_id' => 'agency:'.$agency->id,
            'line_items' => $lineItems,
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

        $live = $this->live($subscription);
        if ($live) {
            $base = $this->pricing->quantitiesFor($agency, $plan, (bool) $agency->sre_feed)[PlanPricing::BASE];
            $this->stripe->post('/v1/subscriptions/'.$subscription->stripe_subscription_id, [
                'items' => [['id' => $subscription->stripe_item_id, 'price' => $this->plans->price($plan, $interval), 'quantity' => $base]],
                'proration_behavior' => 'create_prorations',
                'cancel_at_period_end' => 'false',
            ]);
        }

        $old = ['plan' => $subscription->plan->slug, 'interval' => $subscription->interval->value];
        $subscription->forceFill(['agency_plan_id' => $plan->id, 'interval' => $interval, 'cancel_at_period_end' => false])->save();
        $this->audit->log('subscription.plan_changed', $subscription, $old, ['plan' => $plan->slug, 'interval' => $interval->value], $by);

        // The extra-agent and SRE-feed items move to the new plan's prices too.
        $this->syncAgents($agency, $by, repriced: true);

        return $subscription->refresh();
    }

    /**
     * Turn the socialrealestate.ai feed on or off. On starts now, pro-rated. Off (Sprint 31.4) keeps
     * the feed, and its price, until the next billing date, with an email first; without a paid
     * period to finish it stops now.
     */
    public function setSreFeed(Agency $agency, bool $on, ?User $by = null, bool $lapsed = false): void
    {
        if ($on && $agency->sre_feed_off_at !== null) {
            $agency->forceFill(['sre_feed_off_at' => null])->save(); // turned back on before it ended
            $this->audit->log('subscription.sre_feed_kept', $agency, [], [], $by);
        }
        if ($agency->sre_feed === $on) {
            return;
        }
        $ends = AgencySubscription::query()->where('agency_id', $agency->id)->value('current_period_ends_at');
        $ends = $ends !== null ? Carbon::parse($ends) : null;
        if (! $on && $ends !== null && $ends->isFuture()) {
            if ($agency->sre_feed_off_at === null) {
                $agency->forceFill(['sre_feed_off_at' => $ends])->save();
                $this->audit->log('subscription.sre_feed_ending', $agency, [], ['on' => $ends->toIso8601String(), 'lapsed' => $lapsed], $by);
                Notification::send($agency->principals(), new SreFeedEnding($ends, $lapsed));
            }

            return;
        }
        $agency->forceFill(['sre_feed' => $on, 'sre_feed_off_at' => null])->save();
        $this->audit->log($on ? 'subscription.sre_feed_on' : 'subscription.sre_feed_off', $agency, [], [], $by);
        $this->syncAgents($agency, $by);
    }

    /**
     * Bring the billed agents and the Stripe items in line with the agency today (Sprint 30.1):
     * called when a member joins, leaves or changes role, when an agent's website is switched on
     * or off, when the SRE feed changes, and daily. Changes are pro-rated by Stripe.
     */
    public function syncAgents(Agency $agency, ?User $by = null, bool $repriced = false): ?AgencySubscription
    {
        $subscription = $agency->subscription()->with('plan')->first();
        if ($subscription === null) {
            return null;
        }

        $agents = $this->pricing->billableAgents($agency);
        $quantities = $this->pricing->quantitiesFor($agency, $subscription->plan, (bool) $agency->sre_feed); // each agent at their plan (Sprint 51.5)
        $items = $subscription->stripe_items ?? [];

        if ($this->live($subscription)) {
            $items = $this->syncItems($subscription, $quantities, $items, $repriced);
        }

        $before = $subscription->billed_agents;
        $subscription->forceFill(['billed_agents' => $agents, 'stripe_items' => $items === [] ? null : $items])->save();
        if ($before !== null && $before !== $agents) {
            $this->audit->log('subscription.agents_changed', $subscription, ['agents' => $before], ['agents' => $agents], $by);
        }

        return $subscription;
    }

    /**
     * @param  array<string, int>  $quantities
     * @param  array<string, array{id: string, quantity: int}>  $items
     * @return array<string, array{id: string, quantity: int}>
     */
    private function syncItems(AgencySubscription $subscription, array $quantities, array $items, bool $repriced): array
    {
        $plan = $subscription->plan;
        $interval = $subscription->interval;

        $baseQuantity = $items[PlanPricing::BASE]['quantity'] ?? 1;
        if ($baseQuantity !== $quantities[PlanPricing::BASE] && ! $repriced) {
            $this->stripe->post('/v1/subscription_items/'.$subscription->stripe_item_id, [
                'quantity' => $quantities[PlanPricing::BASE],
                'proration_behavior' => 'create_prorations',
            ]);
        }
        $items[PlanPricing::BASE] = ['id' => (string) $subscription->stripe_item_id, 'quantity' => $quantities[PlanPricing::BASE]];

        $components = array_unique([PlanPricing::EXTRA_AGENT, PlanPricing::SRE_FEED, ...array_keys($quantities), ...array_keys($items)]);
        foreach ($components as $component) {
            if ($component === PlanPricing::BASE) {
                continue;
            }
            $want = $quantities[$component] ?? 0;
            $have = $items[$component] ?? null;

            if ($want > 0 && $have === null) {
                $item = $this->stripe->post('/v1/subscription_items', [
                    'subscription' => $subscription->stripe_subscription_id,
                    'price' => $this->componentPrice($plan, $component, $interval),
                    'quantity' => $want,
                    'proration_behavior' => 'create_prorations',
                ]);
                $items[$component] = ['id' => (string) $item['id'], 'quantity' => $want];
            } elseif ($want > 0 && ($repriced || $have['quantity'] !== $want)) {
                $this->stripe->post('/v1/subscription_items/'.$have['id'], [
                    'price' => $this->componentPrice($plan, $component, $interval),
                    'quantity' => $want,
                    'proration_behavior' => 'create_prorations',
                ]);
                $items[$component] = ['id' => $have['id'], 'quantity' => $want];
            } elseif ($want === 0 && $have !== null) {
                $this->stripe->delete('/v1/subscription_items/'.$have['id'], ['proration_behavior' => 'create_prorations']);
                unset($items[$component]);
            }
        }

        return $items;
    }

    /**
     * Subscriptions Stripe still charges at older prices: from before plans became "+ GST", or at
     * a GST rate HQ has since changed (Sprint 38.4).
     *
     * @return Collection<int, AgencySubscription>
     */
    public function onOldPrices(): Collection
    {
        $rate = Gst::charged() ? Gst::percent() : 0.0;

        return AgencySubscription::query()->with(['plan', 'agency'])->whereNotNull('stripe_item_id')->where('status', '!=', SubscriptionStatus::Cancelled->value)
            ->where(fn ($q) => $q->whereNull('gst_percent')->orWhere('gst_percent', '!=', $rate))->get()
            ->filter(fn (AgencySubscription $s) => $this->live($s))->values();
    }

    /**
     * Moves a subscription to the current prices plus GST from its next billing date (no charge
     * now), and emails the principals what they will pay (Sprint 38.4).
     */
    public function moveToCurrentPrices(AgencySubscription $subscription, User $by): void
    {
        if (! $this->live($subscription)) {
            return;
        }
        $plan = $subscription->plan;
        $items = [['id' => (string) $subscription->stripe_item_id, 'price' => $this->plans->price($plan, $subscription->interval)]];
        foreach ($subscription->stripe_items ?? [] as $component => $have) {
            if ($component !== PlanPricing::BASE) {
                $items[] = ['id' => $have['id'], 'price' => $this->componentPrice($plan, $component, $subscription->interval)];
            }
        }
        $this->stripe->post('/v1/subscriptions/'.$subscription->stripe_subscription_id, [
            'items' => $items,
            'proration_behavior' => 'none', // nothing now: the next bill is at the new prices
        ], idempotencyKey: 'soldly-gst-move-'.$subscription->id.'-'.Gst::percent());

        $old = ['gst_percent' => $subscription->gst_percent];
        $subscription->forceFill(['gst_percent' => Gst::charged() ? Gst::percent() : 0.0, 'gst_moved_at' => now()])->save();
        $this->audit->log('subscription.gst_moved', $subscription, $old, ['gst_percent' => $subscription->gst_percent], $by);

        $quote = $this->pricing->quote($plan, $subscription->interval, $subscription->billed_agents ?? 1, $subscription->agency->sre_feed);
        Notification::send($subscription->agency->principals(), new PricesNowPlusGst($subscription, $quote));
    }

    /** Whether Stripe bills this subscription now (a card is on file and it hasn't ended). */
    private function live(AgencySubscription $subscription): bool
    {
        return $subscription->hasCard() && $subscription->stripe_item_id !== null && $subscription->status !== SubscriptionStatus::Cancelled;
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

        // The plan item, and the extra-agent and SRE-feed items beside it (Sprint 30.1).
        $all = $object['items']['data'] ?? [];
        $all = is_array($all) ? array_values(array_filter($all, 'is_array')) : [];
        $item = $all[0] ?? [];
        $found = null;
        $components = [];
        foreach ($all as $candidate) {
            $priceId = $candidate['price']['id'] ?? null;
            if (! is_string($priceId) || ! isset($candidate['id'])) {
                continue;
            }
            $plan = $this->plans->fromPrice($priceId, is_array($candidate['price']) ? $candidate['price'] : null);
            if ($plan !== null && $found === null) {
                $found = $plan;
                $item = $candidate;

                continue;
            }
            $component = $this->plans->componentFromPrice($priceId, is_array($candidate['price']) ? $candidate['price'] : null);
            // Agents on another plan than the agency's are their own item (Sprint 51.5).
            $pricePlan = $candidate['price']['metadata']['plan'] ?? null;
            if ($component === PlanPricing::EXTRA_AGENT && is_string($pricePlan) && $pricePlan !== $subscription->plan->slug) {
                $component = 'agents:'.$pricePlan;
            }
            if ($component !== null) {
                $components[$component] = ['id' => (string) $candidate['id'], 'quantity' => (int) ($candidate['quantity'] ?? 1)];
            }
        }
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

        if (isset($item['id'])) {
            $attributes['stripe_items'] = [PlanPricing::BASE => ['id' => (string) $item['id'], 'quantity' => (int) ($item['quantity'] ?? 1)], ...$components];
        }
        // The GST its plan price adds, from the price's metadata (Sprint 38.4); older prices have none.
        $gst = $item['price']['metadata']['gst_percent'] ?? null;
        if (is_numeric($gst)) {
            $attributes['gst_percent'] = (float) $gst;
        }

        if ($found !== null) {
            $attributes['agency_plan_id'] = $found[0]->id;
            $attributes['interval'] = $found[1];
        }

        if ($status === SubscriptionStatus::Active && $subscription->converted_at === null) {
            $attributes['converted_at'] = now();
        }
        if ($status === SubscriptionStatus::Cancelled) {
            $attributes['ended_at'] = $subscription->ended_at ?? now();
            app(Partners::class)->cancelled($agency->id); // no longer an active referral (Sprint 40.1)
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

        app(Partners::class)->converted($agency->id); // a referred agency's first payment (Sprint 40.1)
        app(PartnerCommissions::class)->invoicePaid($agency, $invoice); // the referrer's share of this month (Sprint 40.2)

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
                    'description' => (string) ($line['description'] ?? Brand::name().' subscription'),
                    'quantity' => 1,
                    'unit_price_cents' => (int) ($line['amount'] ?? 0),
                    'total_cents' => (int) ($line['amount'] ?? 0),
                ]);
            }
            if ($order->items()->doesntExist()) {
                $order->items()->create(['description' => Brand::name().' subscription', 'quantity' => 1, 'unit_price_cents' => $order->subtotal_cents, 'total_cents' => $order->subtotal_cents]);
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
            throw ValidationException::withMessages(['plan' => 'This agency is not on a '.Brand::name().' plan. Please contact us.']);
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

    /** The Stripe price for one of the plan's extra items; "agents:<plan>" is the extra-agent price of that plan (Sprint 51.5). */
    private function componentPrice(AgencyPlan $plan, string $component, BillingInterval $interval): string
    {
        if (str_starts_with($component, 'agents:')) {
            $other = AgencyPlan::query()->where('slug', substr($component, 7))->firstOrFail();

            return $this->plans->componentPrice($other, PlanPricing::EXTRA_AGENT, $interval);
        }

        return $this->plans->componentPrice($plan, $component, $interval);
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

    /** Daily: feeds scheduled to stop at the billing date stop now (Sprint 31.4). */
    public function endSreFeeds(): int
    {
        $ended = 0;
        Agency::query()->where('sre_feed', true)->whereNotNull('sre_feed_off_at')->where('sre_feed_off_at', '<=', now())->each(function (Agency $agency) use (&$ended): void {
            $agency->forceFill(['sre_feed' => false, 'sre_feed_off_at' => null])->save();
            $this->audit->log('subscription.sre_feed_off', $agency, [], ['scheduled' => true]);
            $this->syncAgents($agency);
            $ended++;
        });

        return $ended;
    }
}
