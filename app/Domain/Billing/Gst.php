<?php

namespace App\Domain\Billing;

/**
 * GST maths in cents. SoldSolo prices include GST (10%), so the GST in a price is one eleventh.
 */
final class Gst
{
    public static function includedIn(int $cents, bool $registered = true): int
    {
        return $registered ? (int) round($cents / 11) : 0;
    }

    public static function dollars(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
