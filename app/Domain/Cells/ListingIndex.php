<?php

namespace App\Domain\Cells;

use App\Domain\Geo\PlaceQuery;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\MainSiteListings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

/**
 * The platform-wide listing index (Sprint 49.5). Each cell writes its own listings as they change (from the
 * outbox), with the search card the main site shows, so the main site can search every cell and portal
 * callbacks can be routed by listing. Listings are still written only in their own cell.
 */
class ListingIndex
{
    public function __construct(private readonly Directory $directory, private readonly MainSiteListings $main) {}

    public static function enabled(): bool
    {
        return (bool) config('cell.global_index');
    }

    public function put(Listing $listing): void
    {
        $storefronts = Cache::remember('cells:index:storefronts', 300, fn () => $this->main->storefronts());
        $key = $listing->agency_id === null ? 0 : (int) $listing->agency_id;
        $onMain = $storefronts->has($key);
        $listing->loadMissing('photos');
        $status = $listing->status->value;
        $type = $listing->listing_type->value;

        $this->directory->connection()->table('listing_index')->upsert([[
            'cell_id' => Cell::id(),
            'listing_id' => $listing->id,
            'public_id' => $listing->public_id,
            'agency_id' => $listing->agency_id,
            'on_main_site' => $onMain,
            'listing_type' => $type,
            'status' => $status,
            'suburb_name' => $listing->suburb_name,
            'postcode' => $listing->postcode,
            'bedrooms' => $listing->bedrooms,
            'property_type' => $listing->property_type,
            'price_min' => $listing->price_min,
            'price_max' => $listing->price_max,
            'rent_per_week' => $listing->rent_per_week,
            'listed_at' => $listing->listed_at,
            'sold_at' => $listing->sold_at,
            'card' => $onMain ? json_encode($this->main->card($listing, $storefronts), JSON_THROW_ON_ERROR) : null,
            'updated_at' => now(),
        ]], ['cell_id', 'listing_id'], ['public_id', 'agency_id', 'on_main_site', 'listing_type', 'status', 'suburb_name', 'postcode', 'bedrooms', 'property_type', 'price_min', 'price_max', 'rent_per_week', 'listed_at', 'sold_at', 'card', 'updated_at']);
    }

    public function forget(int $listingId): void
    {
        $this->directory->connection()->table('listing_index')->where('cell_id', Cell::id())->where('listing_id', $listingId)->delete();
    }

    /** The cell a listing lives in, by the id portals know it by. */
    public function cellForPublicId(string $publicId): ?string
    {
        $cell = $this->directory->connection()->table('listing_index')->where('public_id', strtolower($publicId))->value('cell_id');

        return $cell === null ? null : (string) $cell;
    }

    /**
     * The main site's search across every cell, with the same filters as MainSiteListings::search.
     *
     * @param  array{type?: string|null, suburb?: string|null, min?: int|null, max?: int|null, beds?: int|null, property_type?: string|null, sold?: bool, seller?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function search(array $filters, int $page = 1): LengthAwarePaginator
    {
        $rental = ($filters['type'] ?? null) === 'rent';
        $query = $this->directory->connection()->table('listing_index')->where('on_main_site', true)
            ->where('listing_type', $rental ? ListingType::Rental->value : ListingType::Sale->value);
        if (($filters['seller'] ?? null) === 'private') {
            $query->whereNull('agency_id');
        } elseif (($filters['seller'] ?? null) === 'agency') {
            $query->whereNotNull('agency_id');
        }
        if ($filters['sold'] ?? false) {
            $query->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->orderByDesc('sold_at');
        } else {
            $query->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->orderByDesc('listed_at');
        }
        if (($suburb = trim((string) ($filters['suburb'] ?? ''))) !== '') {
            ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($suburb);
            if (($like = PlaceQuery::like($name)) !== null) {
                $query->whereRaw("lower(suburb_name) like ? escape '!'", [$like]);
            }
            if ($postcode !== null) {
                $query->where('postcode', $postcode);
            }
        }
        if (($beds = $filters['beds'] ?? null) !== null && $beds > 0) {
            $query->where('bedrooms', '>=', $beds);
        }
        if (($type = $filters['property_type'] ?? null) !== null && $type !== '') {
            $query->where('property_type', $type);
        }
        $min = $filters['min'] ?? null;
        $max = $filters['max'] ?? null;
        if ($min !== null) {
            $rental ? $query->where('rent_per_week', '>=', $min) : $query->where(fn ($q) => $q->whereNull('price_max')->orWhere('price_max', '>=', $min));
        }
        if ($max !== null) {
            $rental ? $query->where('rent_per_week', '<=', $max) : $query->where(fn ($q) => $q->whereNull('price_min')->orWhere('price_min', '<=', $max));
        }
        $query->orderByDesc('id');

        $total = (clone $query)->count();
        /** @var list<array<string, mixed>> $cards */
        $cards = array_values($query->forPage($page, 12)->pluck('card')->map(fn ($card) => (array) json_decode((string) $card, true))->all());

        /** @var LengthAwarePaginator<int, array<string, mixed>> $paginator */
        $paginator = new LengthAwarePaginator($cards, $total, 12, $page, ['path' => request()->url(), 'query' => request()->query()]);

        return $paginator;
    }
}
