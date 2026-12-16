<?php

namespace App\Domain\Buyer\Matching;

use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\AgencyScope;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Matching v1: rules plus a score out of 100 for a listing against a buyer's saved search, with
 * the reasons in plain words ("In Manly", "Within your budget", "Has a swimming pool").
 *
 * Hard rules exclude a listing rather than lowering its score: too far away, well outside the
 * budget, the wrong kind of home, a missing must-have, a sale method or seller the buyer ruled
 * out, or not on the storefront the search was made on. Everything else adds to the score, by the
 * weights in config/buyers.php. Only the buyer's own criteria and their activity on SoldSolo are
 * used.
 */
class ListingMatcher
{
    /** @var array<int, Suburb|null> */
    private array $suburbs = [];

    /** Set while scoring a home that is only near (not in) the buyer's chosen suburbs. */
    private bool $nearbyOnly = false;

    /** @var array<int, array<int, true>>|null user id => suburb ids with activity */
    private ?array $activity = null;

    public function __construct(private readonly NearbySuburbs $nearby) {}

    /**
     * Live searches that could match this listing: they include a suburb within the widest
     * radius. Searches whose owner stopped all emails are left out when $forAlerts is true.
     *
     * @return Collection<int, BuyerSearch>
     */
    public function candidates(Listing $listing, bool $forAlerts = true): Collection
    {
        $suburb = $this->listingSuburb($listing);
        if ($suburb === null) {
            return new Collection;
        }
        $ids = $this->nearby->ids($suburb, (float) config('buyers.max_radius_km', 30));

        return BuyerSearch::query()->live()
            ->whereHas('suburbs', fn ($q) => $q->whereIn('suburbs.id', $ids))
            ->when($forAlerts, fn ($q) => $q->whereNotIn('user_id', DB::table('buyer_profiles')->whereNotNull('emails_stopped_at')->select('user_id')))
            ->with(['suburbs', 'storefront'])
            ->get();
    }

    /**
     * Scores every candidate search; returns only the matches, strongest first.
     *
     * @param  iterable<BuyerSearch>  $searches
     * @return list<array{search: BuyerSearch, match: MatchResult}>
     */
    public function matchAll(Listing $listing, iterable $searches, bool $requireLive = true): array
    {
        $searches = collect($searches);
        $this->loadActivity($searches->pluck('user_id')->unique()->all());
        $out = [];
        foreach ($searches as $search) {
            $match = $this->match($search, $listing, $requireLive);
            if ($match !== null) {
                $out[] = ['search' => $search, 'match' => $match];
            }
        }
        usort($out, fn ($a, $b) => $b['match']->score <=> $a['match']->score);

        return $out;
    }

    /**
     * @param  bool  $requireLive  false scores a home that is not live yet (pre-market previews, and
     *                             a seller's estimate or draft) as if it were
     */
    public function match(BuyerSearch $search, Listing $listing, bool $requireLive = true): ?MatchResult
    {
        $this->nearbyOnly = false;
        if ($listing->listing_type !== ListingType::Sale || ($requireLive && $listing->status !== ListingStatus::Active)) {
            return null;
        }
        if (! $this->onStorefront($search->storefront, $listing)) {
            return null;
        }
        if ($search->private_only && $listing->agency_id !== null) {
            return null;
        }
        if ($search->sale_methods !== null && $search->sale_methods !== [] && ! in_array($listing->sale_method?->value, $search->sale_methods, true)) {
            return null;
        }

        $w = (array) config('buyers.weights');
        $reasons = [];
        $score = 0.0;

        foreach (['location', 'type', 'price', 'rooms', 'features'] as $part) {
            $weight = (float) $w[$part];
            $result = match ($part) {
                'location' => $this->location($search, $listing, $weight),
                'type' => $this->type($search, $listing, $weight),
                'price' => $this->price($search, $listing, $weight),
                'rooms' => $this->rooms($search, $listing, $weight),
                'features' => $this->features($search, $listing, $weight),
            };
            if ($result === null) {
                return null;
            }
            [$points, $why] = $result;
            $score += $points;
            array_push($reasons, ...$why);
        }

        [$points, $why] = $this->activity($search, $listing, (float) $w['activity']);
        $score += $points;
        array_push($reasons, ...$why);

        // A home in a neighbouring suburb the buyer didn't choose is never more than a partial match.
        $cap = $this->isNearbyOnly() ? (float) config('buyers.nearby_cap', 60) : 100.0;

        return new MatchResult((int) round(min($cap, $score)), array_slice($reasons, 0, 5));
    }

    /** @return array{0: float, 1: list<string>}|null */
    private function location(BuyerSearch $search, Listing $listing, float $weight): ?array
    {
        $chosen = $search->suburbs;
        foreach ($chosen as $suburb) {
            if (($listing->suburb_id !== null && $listing->suburb_id === $suburb->id)
                || (mb_strtolower($listing->suburb_name) === mb_strtolower($suburb->name) && $listing->postcode === $suburb->postcode)) {
                return [$weight, ['In '.$suburb->name]];
            }
        }

        [$lat, $lng] = $this->point($listing);
        if ($lat === null || $lng === null) {
            return null;
        }
        $best = null;
        foreach ($chosen as $suburb) {
            if ($suburb->latitude === null || $suburb->longitude === null) {
                continue;
            }
            $d = $this->nearby->distance($lat, $lng, (float) $suburb->latitude, (float) $suburb->longitude);
            if ($best === null || $d < $best[0]) {
                $best = [$d, $suburb];
            }
        }
        if ($best === null) {
            return null;
        }
        [$d, $suburb] = $best;
        $radius = $search->radius_km;
        $limit = (float) ($radius ?: config('buyers.nearby_km', 5));
        if ($d > $limit) {
            return null;
        }
        $km = number_format($d, 1);

        if ($radius) {
            return [$weight * (1 - 0.4 * $d / $limit), ["{$km} km from {$suburb->name}"]];
        }
        $this->nearbyOnly = true;

        return [$weight * 0.6 * (1 - 0.5 * $d / $limit), ["Near {$suburb->name} ({$km} km)"]];
    }

    /** @return array{0: float, 1: list<string>}|null */
    private function type(BuyerSearch $search, Listing $listing, float $weight): ?array
    {
        if ($search->property_types === []) {
            return [$weight, []];
        }
        $groups = (array) config('buyers.type_groups');
        foreach ($search->property_types as $group) {
            if (in_array($listing->property_type, (array) ($groups[$group] ?? []), true)) {
                return [$weight, []];
            }
        }

        return null;
    }

    /** @return array{0: float, 1: list<string>}|null */
    private function price(BuyerSearch $search, Listing $listing, float $weight): ?array
    {
        $min = $search->min_price;
        $max = $search->max_price;
        if ($min === null && $max === null) {
            return [$weight, []];
        }
        $lo = $listing->price_min ?? $listing->price_max;
        $hi = $listing->price_max ?? $listing->price_min;
        if ($lo === null || $hi === null) {
            return [$weight * 0.5, ['Price not published']];
        }
        $tolerance = (float) config('buyers.price_tolerance', 0.1);
        if (($max === null || $lo <= $max) && ($min === null || $hi >= $min)) {
            return [$weight, ['Within your budget']];
        }
        if ($max !== null && $lo > $max) {
            return $lo <= $max * (1 + $tolerance) ? [$weight * 0.4, ['Just over your budget']] : null;
        }
        if ($min !== null && $hi < $min) {
            return $hi >= $min * (1 - $tolerance) ? [$weight * 0.6, ['Just under your price range']] : null;
        }

        return null;
    }

    /** @return array{0: float, 1: list<string>}|null */
    private function rooms(BuyerSearch $search, Listing $listing, float $weight): ?array
    {
        $asked = array_filter([
            'beds' => $search->min_bedrooms ?: null,
            'baths' => $search->min_bathrooms ?: null,
            'cars' => $search->min_car_spaces ?: null,
            'land' => $search->min_land_m2 ?: null,
        ]);
        if ($asked === []) {
            return [$weight, []];
        }
        $share = $weight / count($asked);
        $points = 0.0;
        $reasons = [];
        foreach ($asked as $part => $want) {
            $have = match ($part) {
                'beds' => $listing->bedrooms,
                'baths' => $listing->bathrooms,
                'cars' => $listing->car_spaces,
                'land' => $this->landM2($listing),
            };
            if ($have === null) {
                $points += $share * 0.5;

                continue;
            }
            if ($have >= $want) {
                $points += $share;
                $reasons[] = match ($part) {
                    'beds' => "{$have} bedrooms",
                    'baths' => "{$have} bathrooms",
                    'cars' => "{$have} car spaces",
                    'land' => number_format((int) $have).' m² of land',
                };

                continue;
            }
            if ($part === 'beds') {
                if ($want - $have > (int) config('buyers.bedroom_slack', 1)) {
                    return null;
                }
                $points += $share * 0.4;
                $reasons[] = "{$have} bedrooms (you asked for {$want})";
            }
        }

        return [$points, array_slice($reasons, 0, 2)];
    }

    /** @return array{0: float, 1: list<string>}|null */
    private function features(BuyerSearch $search, Listing $listing, float $weight): ?array
    {
        $has = (array) ($listing->features ?? []);
        $labels = array_merge(...array_values((array) config('listing.features')));
        $reasons = [];
        foreach ((array) ($search->features ?? []) as $feature) {
            if (! in_array($feature, $has, true)) {
                return null;
            }
            $reasons[] = 'Has '.mb_strtolower((string) ($labels[$feature] ?? str_replace('_', ' ', $feature)));
        }

        $keywords = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string) $search->keywords)))));
        if ($keywords === []) {
            return [$weight, $reasons];
        }
        $text = mb_strtolower(implode(' ', [(string) $listing->headline, (string) $listing->description, implode(' ', array_map(fn ($f) => (string) ($labels[$f] ?? $f), $has))]));
        $found = array_values(array_filter($keywords, fn (string $k) => str_contains($text, $k)));
        foreach (array_slice($found, 0, 2) as $k) {
            $reasons[] = "Mentions \u{201C}{$k}\u{201D}";
        }

        return [$weight * count($found) / count($keywords), $reasons];
    }

    /** @return array{0: float, 1: list<string>} */
    private function activity(BuyerSearch $search, Listing $listing, float $weight): array
    {
        $this->loadActivity([$search->user_id]);
        $suburbs = $this->activity[$search->user_id] ?? [];
        if ($suburbs === []) {
            return [$weight * 0.4, []];
        }
        $suburb = $this->listingSuburb($listing);

        return $suburb !== null && isset($suburbs[$suburb->id])
            ? [$weight, ['Near homes you have looked at']]
            : [0.0, []];
    }

    /**
     * Suburbs where each buyer saved, inspected or offered on homes.
     *
     * @param  array<int, int>  $userIds
     */
    private function loadActivity(array $userIds): void
    {
        $this->activity ??= [];
        $missing = array_values(array_diff($userIds, array_keys($this->activity)));
        if ($missing === []) {
            return;
        }
        foreach ($missing as $id) {
            $this->activity[$id] = [];
        }
        $add = function ($rows): void {
            foreach ($rows as $row) {
                if ($row->suburb_id !== null) {
                    $this->activity[(int) $row->user_id][(int) $row->suburb_id] = true;
                }
            }
        };
        // A buyer's activity anywhere on the platform (only suburbs are read): across agencies by design.
        $add(AgencyScope::markAcross(DB::table('saved_homes'))->join('listings', 'listings.id', '=', 'saved_homes.listing_id')
            ->whereIn('saved_homes.user_id', $missing)->select('saved_homes.user_id', 'listings.suburb_id')->get());
        $add(AgencyScope::markAcross(DB::table('buyer_links'))->where('buyer_links.linkable_type', 'contact')->whereIn('buyer_links.user_id', $missing)
            ->join('offers', 'offers.contact_id', '=', 'buyer_links.linkable_id')
            ->join('listings', 'listings.id', '=', 'offers.listing_id')
            ->select('buyer_links.user_id', 'listings.suburb_id')->get());
        $add(AgencyScope::markAcross(DB::table('buyer_links'))->where('buyer_links.linkable_type', 'contact')->whereIn('buyer_links.user_id', $missing)
            ->join('inspection_bookings', 'inspection_bookings.contact_id', '=', 'buyer_links.linkable_id')
            ->join('inspections', 'inspections.id', '=', 'inspection_bookings.inspection_id')
            ->join('listings', 'listings.id', '=', 'inspections.listing_id')
            ->select('buyer_links.user_id', 'listings.suburb_id')->get());
    }

    private function isNearbyOnly(): bool
    {
        $nearby = $this->nearbyOnly;
        $this->nearbyOnly = false;

        return $nearby;
    }

    /** Forget activity loaded earlier (between batches, and in tests). */
    public function fresh(): self
    {
        $this->activity = null;
        $this->suburbs = [];

        return $this;
    }

    /**
     * Searches made on an agency's storefront hear about that agency's listings; searches on
     * SoldSolo's own storefront hear about every home on SoldSolo.
     */
    private function onStorefront(?Storefront $storefront, Listing $listing): bool
    {
        if ($storefront === null || $storefront->is_house || $storefront->agency_id === null) {
            return true;
        }

        return $listing->agency_id === $storefront->agency_id;
    }

    public function listingSuburb(Listing $listing): ?Suburb
    {
        $key = $listing->exists ? $listing->id : -spl_object_id($listing);
        if (array_key_exists($key, $this->suburbs)) {
            return $this->suburbs[$key];
        }

        return $this->suburbs[$key] = $listing->suburb_id !== null
            ? Suburb::query()->find($listing->suburb_id)
            : Suburb::query()->whereRaw('lower(name) = ?', [mb_strtolower($listing->suburb_name)])->where('postcode', $listing->postcode)->first();
    }

    /** @return array{0: float|null, 1: float|null} */
    private function point(Listing $listing): array
    {
        if ($listing->latitude !== null && $listing->longitude !== null) {
            return [(float) $listing->latitude, (float) $listing->longitude];
        }
        $suburb = $this->listingSuburb($listing);

        return $suburb?->latitude !== null && $suburb->longitude !== null ? [(float) $suburb->latitude, (float) $suburb->longitude] : [null, null];
    }

    private function landM2(Listing $listing): ?int
    {
        if ($listing->land_area === null) {
            return null;
        }
        $area = (float) $listing->land_area;

        return (int) round(match ($listing->land_area_unit) {
            'ha', 'hectares' => $area * 10000,
            'acres', 'acre' => $area * 4046.86,
            default => $area,
        });
    }
}
