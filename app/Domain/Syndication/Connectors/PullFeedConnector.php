<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;

/** Portals that collect listings from the agency's feed address: nothing to push. */
class PullFeedConnector implements PortalConnector
{
    public function configured(): bool
    {
        return true;
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        return DeliveryResult::waiting("Waiting for {$portal->name} to collect it from the feed address.");
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        return null;
    }
}
