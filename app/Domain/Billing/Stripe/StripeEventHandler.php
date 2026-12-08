<?php

namespace App\Domain\Billing\Stripe;

use App\Domain\Billing\Models\StripeEvent;

interface StripeEventHandler
{
    public function handle(StripeEvent $event): void;
}
