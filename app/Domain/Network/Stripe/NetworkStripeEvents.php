<?php

namespace App\Domain\Network\Stripe;

use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventHandler;
use App\Domain\Network\NetworkMembers;

/** Agents' monthly network fees, on each network's own Stripe account (Sprint 18.1). Events on SoldSolo's account are ignored. */
class NetworkStripeEvents implements StripeEventHandler
{
    public function __construct(private readonly NetworkMembers $members) {}

    public function handle(StripeEvent $event): void
    {
        if ($event->account === null) {
            return;
        }
        $object = $event->object();
        match (true) {
            str_starts_with($event->type, 'checkout.session.') => $this->members->checkoutCompleted($object),
            str_starts_with($event->type, 'customer.subscription.') => $this->members->subscriptionChanged($object),
            $event->type === 'invoice.payment_failed' => $this->members->paymentFailed($object),
            default => null,
        };
    }
}
