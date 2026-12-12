<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;

/**
 * Who may edit a listing in the studio. Sellers edit their own drafts (including after
 * "Changes needed"); the agency's principals and admins edit its listings at any stage before
 * they are sold; the SoldSolo team edits listings on SoldSolo's own storefront.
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
            'agent' => $this->leads($user, $listing) && ! in_array($listing->status, self::CLOSED, true),
            default => false,
        };
    }

    /** The listing agent of an agency listing, still selling in that agency (Sprint 24.2). */
    private function leads(User $user, Listing $listing): bool
    {
        return $listing->agency_id !== null && $listing->seller_id === null && $listing->lead_agent_id === $user->id
            && $user->roleIn($listing->agency_id)?->canSell() === true;
    }

    /** Who may see the listing in the studio and download its marketing pieces. */
    public function canView(User $user, Listing $listing, string $area): bool
    {
        return match ($area) {
            'seller' => $listing->seller_id === $user->id,
            'agency' => $listing->agency_id !== null && $user->roleIn($listing->agency_id) !== null,
            'admin' => $user->isPlatformStaff() && $listing->agency_id === null,
            'agent' => $this->leads($user, $listing),
            default => false,
        };
    }

    /** Who may mark a live listing under offer, sold or withdrawn. */
    public function canChangeStatus(User $user, Listing $listing, string $area): bool
    {
        if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            return false;
        }

        return match ($area) {
            'seller' => $listing->seller_id === $user->id,
            'agency', 'admin', 'agent' => $this->canEdit($user, $listing, $area),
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
