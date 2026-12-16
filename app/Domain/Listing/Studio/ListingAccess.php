<?php

namespace App\Domain\Listing\Studio;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;

/**
 * Who may edit a listing in the studio. Sellers edit their own drafts (including after
 * "Changes needed") and, within limits, their live listings (Sprint 26.4); the agency's principals
 * and admins edit its listings at any stage before they are sold; the SoldSolo team edits listings
 * on SoldSolo's own storefront.
 */
class ListingAccess
{
    private const CLOSED = [ListingStatus::Sold, ListingStatus::Leased, ListingStatus::Archived];

    /** Live listings a seller may still change: price, text, photos and features, re-checked on save. */
    public const SELLER_LIVE = [ListingStatus::Active, ListingStatus::UnderOffer];

    /** What a seller cannot change once a listing is live: it was checked for approval and the portals. */
    public const FIXED_WHEN_LIVE = ['unit_number', 'street_number', 'street_name', 'suburb_id', 'suburb_name', 'state', 'postcode', 'property_type', 'listing_type', 'category'];

    public function canEdit(User $user, Listing $listing, string $area): bool
    {
        return match ($area) {
            'seller' => $listing->seller_id === $user->id && (in_array($listing->status, [ListingStatus::Draft, ListingStatus::Withdrawn], true) || in_array($listing->status, self::SELLER_LIVE, true)),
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
    /** Why an agency or agent sees a listing read-only (Sprint 48.11). */
    public function teamLockReason(Listing $listing): string
    {
        return match ($listing->status) {
            ListingStatus::Sold => 'This home has sold, so the listing is kept as a record and can no longer be changed.',
            ListingStatus::Leased => 'This home has been leased, so the listing is kept as a record and can no longer be changed.',
            default => 'This listing is closed, so it is shown read-only.',
        };
    }

    public function sellerLockReason(Listing $listing): ?string
    {
        return match ($listing->status) {
            ListingStatus::Draft, ListingStatus::Withdrawn, ListingStatus::Active, ListingStatus::UnderOffer => null,
            ListingStatus::PendingApproval => 'Your listing is waiting for approval, so it cannot be changed right now. We will let you know within one business day.',
            ListingStatus::OffMarket => 'Your listing is off the market, so it cannot be changed here. Contact us to bring it back.',
            default => 'Your home has sold, so the listing can no longer be changed.',
        };
    }
}
