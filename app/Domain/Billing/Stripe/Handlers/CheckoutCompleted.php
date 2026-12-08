<?php

namespace App\Domain\Billing\Stripe\Handlers;

use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Payments;
use App\Domain\Billing\Stripe\StripeEventHandler;

/**
 * checkout.session.completed and async_payment_succeeded: the buyer has paid (card payments
 * are paid at once; some methods confirm later).
 */
class CheckoutCompleted implements StripeEventHandler
{
    public function __construct(private readonly Payments $payments) {}

    public function handle(StripeEvent $event): void
    {
        $session = $event->object();
        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid') {
            return;
        }

        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $reference = $session['client_reference_id'] ?? ($metadata['order'] ?? null);
        $order = is_string($reference) ? Order::query()->where('public_id', $reference)->first() : null;
        if ($order === null) {
            return;
        }

        $intent = $session['payment_intent'] ?? null;
        $types = $session['payment_method_types'] ?? [];

        $this->payments->markPaid(
            $order,
            is_string($intent) ? $intent : null,
            is_array($types) && count($types) === 1 && is_string($types[0]) ? $types[0] : 'card',
        );
    }
}
