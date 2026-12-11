<?php

namespace App\Domain\Syndication;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\ListingPortalState;

/** Finds the SoldSolo listing a portal is talking about. */
class PortalListings
{
    /** By the unique id SoldSolo sent (SoldSolo's own id, or one kept from an import). */
    public function byUniqueId(?string $id): ?Listing
    {
        if ($id === null || $id === '') {
            return null;
        }

        return Listing::acrossAgencies()->where('public_id', strtolower($id))->orWhere('reaxml_unique_id', $id)->first();
    }

    /** By the portal's own ad id. */
    public function byExternalId(int $portalId, ?string $id): ?Listing
    {
        $listingId = $id === null ? null : ListingPortalState::query()->where('portal_id', $portalId)->where('external_id', $id)->value('listing_id');

        return $listingId !== null ? Listing::acrossAgencies()->whereKey((int) $listingId)->first() : null;
    }
}
