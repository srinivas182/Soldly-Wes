<?php

namespace App\Domain\Billing\Stripe\Handlers;

use App\Domain\Agency\Seats\AgentSeats;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventHandler;

/** Agency subscription events on SoldSolo's own Stripe account. Events from connected accounts are ignored. */
class SubscriptionChanged implements StripeEventHandler
{
    public function __construct(private readonly AgencyBilling $billing, private readonly AgentSeats $seats) {}

    public function handle(StripeEvent $event): void
    {
        if ($event->account !== null) {
            return;
        }

        if ($this->seats->sync($event->object())) {
            return; // an agent paying for their own plan (Sprint 51.5)
        }
        $this->billing->sync($event->object());
    }
}
