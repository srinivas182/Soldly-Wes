<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;

/**
 * Who may edit a listing in the studio. Sellers edit their own drafts (including after
 * "Changes needed"); the agency's principals and admins edit its listings at any stage before
 * they are sold; the Soldly team edits listings on Soldly's own storefront.
 */
class ListingAccess
{
    private const CLOSED = [ListingStatus::Sold, ListingStatus::Leased, ListingStatus::Archived];

    public function canEdit(User $user, Listing $listing, string $area): bool
    {
        return match ($area) {
            'seller' => $listing->seller_id === $user->id && $listing->status === ListingStatus::Draft,
            'agency' => $listing->agency_id !== null
                && ! in_array($listing->status, self::CLOSED, true)
                && $user->roleIn($listing->agency_id)?->canManageSettings() === true,
            'admin' => $user->isPlatformStaff() && $listing->agency_id === null && ! in_array($listing->status, self::CLOSED, true),
            default => false,
        };
    }

    /** Why a seller cannot edit right now, in plain words, or null when they can. */
    public function sellerLockReason(Listing $listing): ?string
    {
        return match ($listing->status) {
            ListingStatus::Draft => null,
            ListingStatus::PendingApproval => 'Your listing is waiting for approval, so it cannot be changed right now. We will let you know within one business day.',
            default => 'Your listing is live. To change it, contact the team that approved it.',
        };
    }
}
