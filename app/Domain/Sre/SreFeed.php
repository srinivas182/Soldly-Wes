<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;

/**
 * Whether a listing goes to socialrealestate.ai (Sprint 31.2): it follows the package bought. A
 * package with SRE included (Soldly's) or with the SRE channel (an agency's) sends it; a package
 * without SRE doesn't. Listings without a package (agency-run sales) follow the agency's SRE feed
 * switch from Sprint 30.1, or the agency's SRE membership.
 */
class SreFeed
{
    public static function package(Listing $listing): ?SellerPackage
    {
        return $listing->seller_package_id !== null ? SellerPackage::query()->find($listing->seller_package_id) : null;
    }

    public static function packageIncludes(SellerPackage $package): bool
    {
        return $package->includes_sre || in_array('sre', $package->channels ?? [], true);
    }

    public static function wants(Listing $listing): bool
    {
        // Sprint 63.1: connected from socialrealestate.ai, SRE reads it itself; sending it too would double it.
        if (app(SreConnect::class)->covers($listing)) {
            return false;
        }
        $package = self::package($listing);
        if ($package !== null) {
            return self::packageIncludes($package);
        }
        if ($listing->agency_id === null) {
            return false; // a private sale without a package
        }

        return (bool) Agency::query()->whereKey($listing->agency_id)->value('sre_feed') || app(SreMemberships::class)->memberFor($listing) !== null;
    }

    /** The package bought leaves SRE out, so the listing never goes there. */
    public static function excluded(Listing $listing): bool
    {
        $package = self::package($listing);

        return $package !== null && ! self::packageIncludes($package);
    }

    /** Soldly pays SRE for this listing: a private seller's Soldly package with SRE included. */
    public static function paidBySoldly(Listing $listing): bool
    {
        $package = self::package($listing);

        return $package !== null && $package->storefront_id === null && $package->includes_sre;
    }

    /** After a package is bought or changed: add the listing to SRE, or stop sending it. */
    public static function sync(Listing $listing): void
    {
        $portal = Portal::query()->where('connector', 'sre')->where('is_active', true)->first();
        if ($portal === null || ! ListingPortalState::query()->where('listing_id', $listing->id)->exists()) {
            return; // not sent anywhere yet: the defaults decide when it is
        }
        $state = ListingPortalState::query()->where('listing_id', $listing->id)->where('portal_id', $portal->id)->first();
        if (self::wants($listing)) {
            if ($state === null || $state->status === PortalListingStatus::NotSelected) {
                $state ??= new ListingPortalState(['listing_id' => $listing->id, 'portal_id' => $portal->id]);
                $state->forceFill(['status' => PortalListingStatus::Queued, 'attempts' => 0])->save();
                SendToPortal::dispatch($state->id)->afterCommit();
            }
        } elseif (self::excluded($listing) && $state !== null && $state->status !== PortalListingStatus::NotSelected && $state->status !== PortalListingStatus::Removed) {
            $state->forceFill(['status' => PortalListingStatus::Queued, 'attempts' => 0])->save();
            SendToPortal::dispatch($state->id)->afterCommit(); // the connector takes it down
        }
    }
}
