<?php

namespace App\Domain\Syndication\Enums;

/**
 * A listing's state on one portal, as shown in the back office.
 */
enum PortalListingStatus: string
{
    case NotSelected = 'not_selected';
    /** Waiting for the agency's licence to be verified. */
    case OnHold = 'on_hold';
    case Queued = 'queued';
    case Sending = 'sending';
    /** Stored on the portal, waiting for the agency to choose how to list it there (socialrealestate.ai, Sprint 63.1). */
    case Draft = 'draft';
    case Live = 'live';
    case Rejected = 'rejected';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::NotSelected => 'Not selected',
            self::OnHold => 'Waiting for licence check',
            self::Queued => 'Queued',
            self::Sending => 'Sending',
            self::Draft => 'Draft on the portal',
            self::Live => 'Live',
            self::Rejected => 'Rejected',
            self::Removed => 'Removed',
        };
    }
}
