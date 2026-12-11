<?php

namespace App\Domain\Billing\Stripe\Handlers;

use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventHandler;

/** Agency subscription events on SoldSolo's own Stripe account. Events from connected accounts are ignored. */
class InvoicePaymentFailed implements StripeEventHandler
{
    public function __construct(private readonly AgencyBilling $billing) {}

    public function handle(StripeEvent $event): void
    {
        if ($event->account !== null) {
            return;
        }

        $this->billing->paymentFailed($event->object());
    }
}
