<?php

namespace App\Domain\Listing\Public;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every home in one search on the Soldly main site (Sprint 29.1): listings from all active
 * agency storefronts that show on the main site, and private sellers' listings on SoldSolo's own
 * storefront. Each result links to the listing's own page on its storefront, where enquiries,
 * inspections and offers already work and the agency keeps the credit.
 */
class MainSiteListings
{
    /** Marks a visit that came from the main site, so an enquiry can say where it started. */
    public const FROM = 'main';

    public function __construct(private readonly PublicListings $listings) {}

    /**
     * Storefronts whose listings show on the main site, keyed by agency id (0 for private sellers).
     *
     * @return Collection<int, Storefront>
     */
    public function storefronts(): Collection
    {
        return Storefront::query()->active()
            ->where(fn (Builder $q) => $q->where('is_house', true)->orWhere(fn (Builder $a) => $a->whereNotNull('agency_id')->where('show_on_main_site', true)))
            ->with('agency:id,name')
            ->get()
            ->keyBy(fn (Storefront $s) => $s->is_house ? 0 : (int) $s->agency_id);
    }

    /**
     * @param  array{type?: string|null, suburb?: string|null, min?: int|null, max?: int|null, beds?: int|null, property_type?: string|null, sold?: bool, seller?: string|null}  $filters
     * @param  Collection<int, Storefront>  $storefronts  from storefronts()
     * @return LengthAwarePaginator<int, Listing>
     */
    public function search(array $filters, Collection $storefronts): LengthAwarePaginator
    {
        $agencyIds = $storefronts->keys()->filter(fn (int $id) => $id !== 0)->values()->all();
        $private = $storefronts->has(0);
        $seller = $filters['seller'] ?? null;

        $query = Listing::acrossAgencies()->with('photos')->where(function (Builder $q) use ($agencyIds, $private, $seller) {
            $q->whereRaw('1 = 0');
            if ($private && $seller !== 'agency') {
                $q->orWhereNull('agency_id');
            }
            if ($agencyIds !== [] && $seller !== 'private') {
                $q->orWhereIn('agency_id', $agencyIds);
            }
        });

        if ($filters['sold'] ?? false) {
            $query->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->latest('sold_at');
        } else {
            $query->published()->latest('listed_at');
        }
        $this->listings->applyFilters($query, $filters);

        return $query->paginate(12)->withQueryString();
    }

    /**
     * A search result card with full addresses on the listing's own storefront.
     *
     * @param  Collection<int, Storefront>  $storefronts
     * @return array<string, mixed>
     */
    public function card(Listing $listing, Collection $storefronts): array
    {
        $storefront = $storefronts->get($listing->agency_id === null ? 0 : (int) $listing->agency_id);
        $card = $this->listings->card($listing);
        if ($storefront === null) {
            return $card;
        }
        /** @var ListingMedia|null $cover */
        $cover = $listing->photos->sortBy('position')->first();
        $card['url'] = $storefront->url($this->listings->path($listing)).'?from='.self::FROM;
        $card['photo'] = $cover !== null && isset($cover->variant_paths['medium']) ? $storefront->url($this->listings->photoUrl($listing, $cover, 'medium')) : null;
        $card['listed_by'] = $storefront->is_house
            ? ($listing->listing_type === ListingType::Rental ? 'Private landlord' : 'Private seller') // Sprint 30.8
            : ($storefront->agency->name ?? $storefront->name);

        return $card;
    }
}
