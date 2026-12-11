<?php

namespace App\Domain\Listing\Enums;

/**
 * Where a listing is in its life, and which moves between statuses are allowed.
 */
enum ListingStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Active = 'active';
    case UnderOffer = 'under_offer';
    case Sold = 'sold';
    case Leased = 'leased';
    case OffMarket = 'off_market';
    case Withdrawn = 'withdrawn';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Awaiting approval',
            self::Active => 'For sale',
            self::UnderOffer => 'Under offer',
            self::Sold => 'Sold',
            self::Leased => 'Leased',
            self::OffMarket => 'Off market',
            self::Withdrawn => 'Withdrawn',
            self::Archived => 'Archived',
        };
    }

    /** Shown to buyers on SoldSolo and sent to portals. */
    public function isPublic(): bool
    {
        return in_array($this, [self::Active, self::UnderOffer], true);
    }

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::PendingApproval, self::Active, self::OffMarket, self::Archived],
            self::PendingApproval => [self::Draft, self::Active, self::Withdrawn],
            self::Active => [self::UnderOffer, self::Sold, self::Leased, self::OffMarket, self::Withdrawn],
            self::UnderOffer => [self::Active, self::Sold, self::Leased, self::Withdrawn],
            self::OffMarket => [self::Active, self::Sold, self::Withdrawn, self::Archived],
            self::Withdrawn => [self::Draft, self::Active, self::Archived],
            self::Sold, self::Leased => [self::Archived],
            self::Archived => [],
        };
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    /** The REAXML status attribute for this status. */
    public function reaxmlStatus(): string
    {
        return match ($this) {
            self::Active, self::UnderOffer => 'current',
            self::Sold => 'sold',
            self::Leased => 'leased',
            self::OffMarket => 'offmarket',
            default => 'withdrawn',
        };
    }
}
