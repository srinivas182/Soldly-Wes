<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;

/**
 * Sends listings to one kind of portal. A listing that is no longer public (withdrawn, off the
 * market) is removed. Throw PortalUnavailable for failures worth retrying.
 */
interface PortalConnector
{
    /**
     * @throws PortalUnavailable
     */
    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult;

    /**
     * The portal's verdict on an earlier send (state->report_ref), or null if it is not ready yet.
     *
     * @throws PortalUnavailable
     */
    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult;

    /** Whether the connector has what it needs (keys, addresses) to send at all. */
    public function configured(): bool;
}
