<?php

namespace App\Domain\Syndication\Enums;

/**
 * A listing's state on one portal, as shown in the back office.
 */
enum PortalListingStatus: string
{
    case NotSelected = 'not_selected';
    case Queued = 'queued';
    case Sending = 'sending';
    case Live = 'live';
    case Rejected = 'rejected';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::NotSelected => 'Not selected',
            self::Queued => 'Queued',
            self::Sending => 'Sending',
            self::Live => 'Live',
            self::Rejected => 'Rejected',
            self::Removed => 'Removed',
        };
    }
}
