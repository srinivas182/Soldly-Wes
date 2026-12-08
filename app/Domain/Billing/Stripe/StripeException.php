<?php

namespace App\Domain\Billing\Stripe;

use RuntimeException;

class StripeException extends RuntimeException
{
    public function __construct(string $message, int $status = 0, public readonly mixed $stripeCode = null)
    {
        parent::__construct($message, $status);
    }
}
