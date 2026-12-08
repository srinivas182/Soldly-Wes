<?php

namespace App\Domain\Billing\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    /** Nothing to pay (free package or 100% promo code). */
    case Free = 'free';
    case PartlyRefunded = 'partly_refunded';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting payment',
            self::Paid => 'Paid',
            self::Free => 'No charge',
            self::PartlyRefunded => 'Partly refunded',
            self::Refunded => 'Refunded',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::Free, self::PartlyRefunded], true);
    }
}
