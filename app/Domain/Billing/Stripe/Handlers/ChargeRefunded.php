<?php

namespace App\Domain\Billing\Stripe\Handlers;

use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Stripe\StripeEventHandler;

/**
 * charge.refunded: keeps refunds in step, including refunds made directly in Stripe (an agency
 * refunding in its own dashboard still gets an adjustment note issued).
 */
class ChargeRefunded implements StripeEventHandler
{
    public function __construct(private readonly Payments $payments) {}

    public function handle(StripeEvent $event): void
    {
        $charge = $event->object();
        $intent = $charge['payment_intent'] ?? null;
        $order = is_string($intent) ? Order::query()->where('stripe_payment_intent_id', $intent)->first() : null;
        if ($order === null) {
            return;
        }

        $list = is_array($charge['refunds'] ?? null) ? $charge['refunds'] : [];
        $refunds = is_array($list['data'] ?? null) ? $list['data'] : [];

        foreach ($refunds as $data) {
            if (! is_array($data) || ! is_string($data['id'] ?? null)) {
                continue;
            }

            $refund = Refund::query()->where('stripe_refund_id', $data['id'])->first()
                ?? Refund::query()->create([
                    'order_id' => $order->id,
                    'amount_cents' => is_numeric($data['amount'] ?? null) ? (int) $data['amount'] : 0,
                    'reason' => 'Refunded in Stripe',
                    'stripe_refund_id' => $data['id'],
                ]);

            $this->payments->recordRefund($refund, $data['id'], is_string($data['status'] ?? null) ? $data['status'] : 'pending');
        }
    }
}
