<?php

namespace App\Domain\Syndication;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Connectors\ListingLoopConnector;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;

/**
 * A pre-market preview (Sprint 9) is also offered on Listing Loop when the agency has connected
 * its Listing Loop account (Sprint 13.5). Drafts have no portal list yet, so the Listing Loop
 * entry is added here; the main portals are untouched until the listing is approved.
 */
class ListingLoopPreviews
{
    public function __construct(private readonly PortalAccounts $accounts) {}

    /** True when the preview was queued for Listing Loop. */
    public function queue(Listing $listing): bool
    {
        $portal = Portal::query()->where('connector', 'listingloop')->where('is_active', true)->first();
        if ($portal === null || $this->accounts->for($listing, $portal) === null || ListingLoopConnector::eagleSends($listing->agency_id)) {
            return false;
        }
        $state = ListingPortalState::query()->firstOrCreate(['listing_id' => $listing->id, 'portal_id' => $portal->id], ['status' => PortalListingStatus::Queued]);
        if ($state->status !== PortalListingStatus::Queued) {
            $state->forceFill(['status' => PortalListingStatus::Queued, 'attempts' => 0])->save();
        }
        SendToPortal::dispatch($state->id);

        return true;
    }
}
