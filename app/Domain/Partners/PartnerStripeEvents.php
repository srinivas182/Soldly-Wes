<?php

namespace App\Domain\Partners;

use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventHandler;

/** charge.refunded for an agency's subscription invoice: the partner's commission comes back (Sprint 40.2). */
class PartnerStripeEvents implements StripeEventHandler
{
    public function __construct(private readonly PartnerCommissions $commissions) {}

    public function handle(StripeEvent $event): void
    {
        $charge = $event->object();
        $invoice = $charge['invoice'] ?? null;
        if (is_string($invoice) && $invoice !== '' && is_numeric($charge['amount'] ?? null) && is_numeric($charge['amount_refunded'] ?? null)) {
            $this->commissions->refunded($invoice, (int) $charge['amount'], (int) $charge['amount_refunded']);
        }
    }
}
