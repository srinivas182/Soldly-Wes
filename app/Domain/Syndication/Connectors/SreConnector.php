<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Sre\SreDiscounts;
use App\Domain\Sre\SreFeed;
use App\Domain\Sre\SreMemberships;
use App\Domain\Sre\SrePackages;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Support\Brand;

/**
 * socialrealestate.ai takes members' listings through SoldSolo's signed webhooks and Listings API
 * (Sprint 5.3, 5.4), applies its own rules and quotas, and reports back with the status endpoint.
 * So "sending" here only checks membership: SRE already has access when the owner is a member.
 */
class SreConnector implements PortalConnector
{
    public function __construct(private readonly SreMemberships $memberships, private readonly SreDiscounts $discounts, private readonly SrePackages $packages) {}

    public function configured(): bool
    {
        return SreMemberships::apiClient() !== null;
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        if (! in_array($listing->status, PublicListings::VISIBLE, true)) {
            return DeliveryResult::removed();
        }
        if (SreFeed::excluded($listing)) {
            return DeliveryResult::removed(); // the package bought doesn't include SRE (Sprint 31.2)
        }
        if (! SreFeed::paidBySoldly($listing) && $this->memberships->memberFor($listing) === null) {
            // Sprint 63.2: the simplest way now is to connect from socialrealestate.ai or the agency's own page.
            $percent = $this->discounts->agencyPercent();

            return DeliveryResult::waiting('Connect socialrealestate.ai (Portals and integrations, socialrealestate.ai) and every listing goes there by itself.'
                .($percent > 0 ? " Paid socialrealestate.ai members also pay {$percent}% less for ".Brand::name().'.' : ''));
        }
        if ($state->status === PortalListingStatus::Live) {
            return DeliveryResult::live($state->ad_url, $state->external_id, 'Updated on socialrealestate.ai.');
        }

        $this->packages->orderDefault($listing); // the agency's default SRE package (Sprint 31.2)

        return new DeliveryResult(PortalListingStatus::Sending, 'Sent to socialrealestate.ai; waiting for it to confirm.', null, $listing->public_id, null);
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        return null; // socialrealestate.ai reports through POST /api/v1/listings/{id}/portal-status
    }
}
