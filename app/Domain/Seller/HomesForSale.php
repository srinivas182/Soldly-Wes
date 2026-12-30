<?php

namespace App\Domain\Seller;

use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * "Homes for sale" on the main site (Sprint 70.8, owner 30 Dec 2026): every home private sellers are selling with
 * Soldly, with search. Only HQ private listings (never an agency's), shown while private selling is open. Each card
 * opens the listing's own page on Soldly Homes, where buyers book, ask and make offers.
 */
class HomesForSale
{
    /** The quick filters under the search. */
    public const SHOW = ['open' => 'Open this week', 'new' => 'New this week', 'under-offer' => 'Under offer', 'land' => 'Land', 'units' => 'Units'];

    public const SORTS = ['newest' => 'Newest first', 'price-low' => 'Price: low to high', 'price-high' => 'Price: high to low'];

    public function __construct(private readonly PublicListings $listings) {}

    /**
     * @param  array{suburb?: string|null, property_type?: string|null, min?: int|null, max?: int|null, beds?: int|null, baths?: int|null, show?: string|null, sort?: string|null}  $filters
     * @return array{homes: list<array<string, mixed>>, total: int, page: int, last_page: int, next: int|null}
     */
    public function search(array $filters, int $page = 1): array
    {
        $house = Storefront::query()->where('is_house', true)->first();
        if ($house === null) {
            return ['homes' => [], 'total' => 0, 'page' => 1, 'last_page' => 1, 'next' => null];
        }

        $query = $this->listings->owned($house)->with('photos')->published();
        $this->listings->applyFilters($query, ['type' => 'sale', 'suburb' => $filters['suburb'] ?? null, 'property_type' => $filters['property_type'] ?? null,
            'min' => $filters['min'] ?? null, 'max' => $filters['max'] ?? null, 'beds' => $filters['beds'] ?? null]);
        if (($baths = $filters['baths'] ?? null) !== null && $baths > 0) {
            $query->where('bathrooms', '>=', $baths);
        }
        $this->show($query, (string) ($filters['show'] ?? ''));

        match ($filters['sort'] ?? 'newest') {
            'price-low' => $query->orderByRaw('coalesce(price_min, price_max) asc nulls last'),
            'price-high' => $query->orderByRaw('coalesce(price_max, price_min) desc nulls last'),
            default => $query->latest('listed_at'),
        };

        $paged = $query->paginate(12, ['*'], 'page', max(1, $page));
        /** @var list<Listing> $items */
        $items = array_values($paged->items());
        $opens = $this->nextOpens(array_combine(array_map(fn (Listing $l) => $l->id, $items), array_map(fn (Listing $l) => (string) $l->state, $items)));

        return [
            'homes' => array_map(fn (Listing $l) => [
                ...$this->listings->card($l),
                'url' => $this->listings->absoluteUrl($l),
                'photos' => $l->photos->count(),
                'is_new' => $l->listed_at !== null && $l->listed_at->greaterThan(now()->subDays(7)),
                'next_open' => $opens[$l->id] ?? null,
                'private_times' => $l->seller_manages_inspections === true && ! isset($opens[$l->id]),
            ], $items),
            'total' => $paged->total(),
            'page' => $paged->currentPage(),
            'last_page' => $paged->lastPage(),
            'next' => $paged->hasMorePages() ? $paged->currentPage() + 1 : null,
        ];
    }

    /** @param  Builder<Listing>  $query */
    private function show(Builder $query, string $show): void
    {
        match ($show) {
            'open' => $query->whereHas('inspections', fn (Builder $q) => $q->where('type', InspectionType::OpenHome->value)
                ->whereBetween('starts_at', [now(), now()->addDays(7)])),
            'new' => $query->where('listed_at', '>=', now()->subDays(7)),
            'under-offer' => $query->where('status', ListingStatus::UnderOffer->value),
            'land' => $query->where('property_type', 'land'),
            'units' => $query->whereIn('property_type', ['unit', 'apartment', 'flat', 'studio']),
            default => null,
        };
        $query->where('listing_type', ListingType::Sale->value);
    }

    /**
     * The next open home of each listing, in the property's own time zone.
     *
     * @param  array<int, string>  $states  listing id => state
     * @return array<int, string>
     */
    private function nextOpens(array $states): array
    {
        $ids = array_keys($states);
        if ($ids === []) {
            return [];
        }
        $out = [];
        Inspection::query()->whereIn('listing_id', $ids)->where('type', InspectionType::OpenHome->value)->where('starts_at', '>', now())
            ->orderBy('starts_at')->get()
            ->each(function (Inspection $i) use (&$out, $states): void {
                if (isset($out[$i->listing_id])) {
                    return;
                }
                $zone = (string) config('sale.timezones.'.strtoupper($states[$i->listing_id] ?? ''), 'Australia/Sydney');
                $start = Carbon::parse($i->starts_at)->timezone($zone);
                $end = Carbon::parse($i->ends_at)->timezone($zone);
                $out[$i->listing_id] = 'Open '.$start->format('D j M, g:ia').' to '.$end->format('g:ia');
            });

        return $out;
    }
}
