<?php

namespace App\Domain\Syndication;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;

/**
 * Chooses the portals a listing goes to when it is published: the default portals that suit
 * it (realestate.com.au first). Every package can send everywhere; the agency or storefront
 * can untick any portal or add others.
 */
class PortalSelection
{
    public function __construct(private readonly PortalStatus $status) {}

    /**
     * @param  list<string>  $keys  portals the approver ticked; empty means the defaults
     */
    public function ensure(Listing $listing, array $keys = []): void
    {
        if (ListingPortalState::query()->where('listing_id', $listing->id)->exists()) {
            return;
        }
        $agencyId = $listing->agency_id ?? (config('syndication.house_agency_id') !== null ? (int) config('syndication.house_agency_id') : null);
        $agency = $agencyId !== null ? Agency::query()->find($agencyId) : null;
        $status = $agency !== null && $agency->canPublishToPortals() ? PortalListingStatus::Queued : PortalListingStatus::OnHold;

        $portals = $keys === []
            ? $this->status->defaults($listing)
            : Portal::query()->where('is_active', true)->whereIn('key', $keys)->orderBy('sort_order')->get()->filter(fn (Portal $p) => $p->suits($listing))->all();
        foreach ($portals as $portal) {
            $state = ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => $portal->id, 'status' => $status]);
            if ($status === PortalListingStatus::Queued) {
                SendToPortal::dispatch($state->id);
            }
        }
    }
}
