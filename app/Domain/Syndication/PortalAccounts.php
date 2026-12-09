<?php

namespace App\Domain\Syndication;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;

/**
 * The agency account a listing is sent under: the listing's agency, or for private sales on
 * Soldly's own storefront, the licensed partner agency.
 */
class PortalAccounts
{
    public static function agencyIdFor(Listing $listing): ?int
    {
        if ($listing->agency_id !== null) {
            return $listing->agency_id;
        }
        $house = config('syndication.house_agency_id');

        return $house !== null && $house !== '' ? (int) $house : null;
    }

    public function for(Listing $listing, Portal $portal): ?AgencyPortalAccount
    {
        $agencyId = self::agencyIdFor($listing);
        if ($agencyId === null) {
            return null;
        }

        return AgencyPortalAccount::query()->withoutGlobalScopes()
            ->where('agency_id', $agencyId)->where('portal_id', $portal->id)->where('status', 'connected')->first();
    }
}
