<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Billing\Events\OrderRefunded;
use App\Domain\Billing\Invoices\InvoiceIssuer;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Billing\Promo\PromoCodes;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SrePayment;
use App\Domain\Sre\SreStripe;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Takes payment for orders through Stripe Checkout, records the result, and refunds.
 *
 * SoldSolo's own sales are charged on SoldSolo's Stripe account. An agency's sales are charged
 * directly on the agency's own Stripe account (Stripe Connect standard accounts), so the money
 * goes to the agency and the agency is the seller of record.
 */
class Payments
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly InvoiceIssuer $invoices,
        private readonly AuditLogger $audit,
        private readonly PromoCodes $promoCodes,
    ) {}

    /**
     * Starts Stripe Checkout for an order and returns the page to send the buyer to.
     *
     * @param  list<string>  $methods
     */
    public function checkout(Order $order, string $successUrl, string $cancelUrl, array $methods = ['card']): string
    {
        if ($order->total_cents === 0) {
            $this->markPaid($order, null, 'none');

            return $successUrl;
        }

        $order->loadMissing('items');
        $params = [
            'mode' => 'payment',
            'customer_email' => $order->buyer_email,
            'client_reference_id' => $order->public_id,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'payment_method_types' => $methods,
            'metadata' => ['order' => $order->public_id],
            'payment_intent_data' => ['metadata' => ['order' => $order->public_id]],
            'line_items' => $this->lineItems($order),
        ];

        if ($order->discount_cents > 0) {
            // Stripe Checkout cannot take a negative line, so the discount is applied by charging
            // the order total as a single line with the items listed in its description.
            $params['line_items'] = [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'aud',
                    'unit_amount' => $order->total_cents,
                    'product_data' => ['name' => $order->items->pluck('description')->join(', ').' (discount applied)'],
                ],
            ]];
        }

        $fee = (int) round($order->total_cents * ((int) config('services.stripe.application_fee_bps')) / 10000);
        if ($order->stripe_account !== null && $fee > 0) {
            $params['payment_intent_data']['application_fee_amount'] = $fee;
        }

        // Sprint 48.1: on Soldly's own sales, the SRE part goes to SRE's Stripe account with the charge,
        // and the buyer's card is saved (they are told) for SRE packages and later purchases.
        $sre = app(SreStripe::class);
        if ($order->stripe_account === null && $sre->enabled()) {
            $sreCents = (int) $order->items->where('kind', 'sre')->sum('total_cents');
            if ($sreCents > 0 && $sreCents <= $order->total_cents) {
                $params['payment_intent_data']['transfer_data'] = ['destination' => (string) $sre->account(), 'amount' => $sreCents];
                $params['payment_intent_data']['transfer_group'] = 'order-'.$order->public_id;
                $order->forceFill(['sre_transfer_cents' => $sreCents])->save();
            }
            $user = $order->user_id !== null ? User::query()->find($order->user_id) : null;
            if ($user !== null && $methods === ['card']) {
                unset($params['customer_email']);
                $params['customer'] = app(Customers::class)->forUser($user);
                $params['payment_intent_data']['setup_future_usage'] = 'off_session';
                $params['custom_text'] = ['submit' => ['message' => 'Your card is saved securely with Stripe for socialrealestate.ai packages and later purchases. You can remove it at any time.']];
            }
        }

        $session = $this->stripe->post('/v1/checkout/sessions', $params, $order->stripe_account, 'checkout-'.$order->public_id.'-'.$order->updated_at?->timestamp);
        $order->forceFill(['stripe_checkout_session_id' => $session['id'] ?? null])->save();

        $url = $session['url'] ?? null;
        if (! is_string($url)) {
            throw new InvalidArgumentException('Stripe did not return a checkout page.');
        }

        return $url;
    }

    /** Records payment, issues the invoice and lets the rest of the system fulfil the order. */
    public function markPaid(Order $order, ?string $paymentIntent, ?string $method): void
    {
        $paid = DB::transaction(function () use ($order, $paymentIntent, $method): bool {
            $fresh = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($fresh->status !== OrderStatus::Pending) {
                $order->setRawAttributes($fresh->getAttributes(), true);

                return false;
            }

            $fresh->forceFill([
                'status' => $fresh->total_cents === 0 ? OrderStatus::Free : OrderStatus::Paid,
                'stripe_payment_intent_id' => $paymentIntent,
                'payment_method' => $method,
                'paid_at' => now(),
            ])->save();
            $order->setRawAttributes($fresh->getAttributes(), true);

            return true;
        });

        if ($paid) {
            if ($order->promo_code_id !== null && ($promo = PromoCode::query()->find($order->promo_code_id)) !== null) {
                $this->promoCodes->redeem($promo);
            }
            $this->audit->log('order.paid', $order, [], ['total_cents' => $order->total_cents, 'method' => $method]);
            if ($order->sre_transfer_cents > 0) {
                // The SRE part went to SRE with the charge (Sprint 48.1).
                SrePayment::query()->create(['kind' => 'package_part', 'order_id' => $order->id, 'listing_id' => $order->listing_id, 'agency_id' => $order->agency_id,
                    'payer_user_id' => $order->user_id, 'payer' => 'user', 'amount_cents' => $order->sre_transfer_cents, 'status' => 'paid',
                    'stripe_payment_intent_id' => $paymentIntent, 'paid_at' => now()]);
            }
            // Listeners that do slow work are queued, so this cannot fail half way.
            OrderPaid::dispatch($order);
        }

        // Issuing is idempotent, so a retry after a failure here still issues the invoice.
        if ($order->total_cents > 0 && $order->status->isSettled()) {
            $this->invoices->forOrder($order);
        }
    }

    /** Refunds all or part of a paid order on the account that took the payment. */
    public function refund(Order $order, ?int $amountCents, string $reason, ?User $by): Refund
    {
        $amount = $amountCents ?? $order->refundableCents();
        if ($amount <= 0 || $amount > $order->refundableCents() || $order->stripe_payment_intent_id === null) {
            throw new InvalidArgumentException('Nothing to refund for this order.');
        }

        $refund = Refund::query()->create([
            'order_id' => $order->id,
            'amount_cents' => $amount,
            'reason' => $reason,
            'refunded_by' => $by?->id,
        ]);

        $result = $this->stripe->post('/v1/refunds', [
            'payment_intent' => $order->stripe_payment_intent_id,
            'amount' => $amount,
            'metadata' => ['order' => $order->public_id, 'refund' => (string) $refund->id],
            // Sprint 48.1: SRE's share of a refund comes back from SRE's account in proportion.
            ...($order->sre_transfer_cents > 0 ? ['reverse_transfer' => 'true'] : []),
        ], $order->stripe_account, 'refund-'.$refund->id);

        $this->recordRefund($refund, (string) ($result['id'] ?? ''), (string) ($result['status'] ?? 'pending'));
        $this->audit->log('order.refunded', $order, [], ['amount_cents' => $amount, 'reason' => $reason], $by);

        return $refund;
    }

    /** Stores Stripe's answer for a refund; when it has gone through, the order and documents follow. */
    public function recordRefund(Refund $refund, string $stripeId, string $status): void
    {
        $refund->forceFill(['stripe_refund_id' => $stripeId !== '' ? $stripeId : $refund->stripe_refund_id, 'status' => $status === 'succeeded' ? 'succeeded' : ($status === 'failed' ? 'failed' : 'pending')])->save();

        if ($refund->status !== 'succeeded') {
            return;
        }

        DB::transaction(function () use ($refund): void {
            $order = Order::query()->lockForUpdate()->findOrFail($refund->order_id);
            $total = (int) Refund::query()->where('order_id', $order->id)->where('status', 'succeeded')->sum('amount_cents');
            $order->forceFill([
                'refunded_cents' => $total,
                'status' => $total >= $order->total_cents ? OrderStatus::Refunded : OrderStatus::PartlyRefunded,
            ])->save();
            if ($order->status === OrderStatus::Refunded && $order->sre_transfer_cents > 0) {
                // SRE's part came back with the refund (Sprint 48.1).
                SrePayment::query()->where('order_id', $order->id)->where('status', 'paid')->update(['status' => 'refunded', 'refunded_at' => now()]);
            }
        });

        $this->invoices->forRefund($refund->refresh());
        OrderRefunded::dispatch($refund);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lineItems(Order $order): array
    {
        $lines = [];
        foreach ($order->items as $item) {
            $lines[] = [
                'quantity' => $item->quantity,
                'price_data' => [
                    'currency' => 'aud',
                    'unit_amount' => $item->unit_price_cents,
                    'tax_behavior' => 'inclusive',
                    'product_data' => ['name' => $item->description],
                ],
            ];
        }

        return $lines;
    }
}
