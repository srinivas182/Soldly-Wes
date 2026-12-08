<?php

namespace App\Domain\Agency\Enums;

enum SubscriptionStatus: string
{
    /** Free trial, card not needed yet. */
    case Trialing = 'trialing';
    case Active = 'active';
    /** A payment failed; the grace period is running. */
    case PastDue = 'past_due';
    /** Trial ended without a card, or grace ran out. Live listings stay live; new ones wait. */
    case Paused = 'paused';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => 'Free trial',
            self::Active => 'Active',
            self::PastDue => 'Payment overdue',
            self::Paused => 'Paused',
            self::Cancelled => 'Cancelled',
        };
    }

    public function allowsNewListings(): bool
    {
        return in_array($this, [self::Trialing, self::Active, self::PastDue], true);
    }

    /** Map a Stripe subscription status onto ours. */
    public static function fromStripe(string $status): self
    {
        return match ($status) {
            'trialing' => self::Trialing,
            'active' => self::Active,
            'past_due', 'unpaid', 'incomplete' => self::PastDue,
            'paused' => self::Paused,
            default => self::Cancelled, // canceled, incomplete_expired
        };
    }
}
