<?php

namespace App\Domain\Buyer\Matching;

use App\Domain\Buyer\Models\BuyerBrief;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Valuation\PropertyType;
use Illuminate\Support\Facades\DB;

/**
 * Real demand for a home, from scored matching (Sprint 9.3, replacing the Sprint 1 counter): how
 * many buyers match closely (a score of 70 or more) and how many partly, counted once per buyer.
 * Counts below the threshold are never shown as a number, so a thin market isn't overstated and no
 * buyer can be singled out. Never identities.
 */
class DemandCounter
{
    public const THRESHOLD = 3;

    public const STRONG = 70;

    /** Price steps tried for the "more buyers if the price guide starts lower" hint. */
    private const HINT_STEPS = [0.95, 0.9];

    public function __construct(private readonly ListingMatcher $matcher) {}

    /**
     * Demand for a listing (live or not yet live): scored as if it were live.
     *
     * @return array{strong: int, partial: int, total: int}
     */
    public function forListing(Listing $listing): array
    {
        $probe = $listing->replicate();
        $probe->status = ListingStatus::Active;

        return $this->count($probe);
    }

    /**
     * Demand for a property that isn't listed yet (the free estimate).
     *
     * @return array{strong: int, partial: int, total: int}
     */
    public function forProperty(Suburb $suburb, PropertyType $type, ?int $bedrooms, ?int $price): array
    {
        return $this->count($this->probe($suburb, $type, $bedrooms, $price));
    }

    /**
     * What a seller or the estimate page shows: numbers only at the threshold or above, and a
     * price-guide hint when a lower starting price would reach at least three more buyers.
     *
     * @param  array{strong: int, partial: int, total: int}  $counts
     * @param  array{price: int, extra: int}|null  $hint
     * @return array{count: int|null, strong: int|null, partial: int|null, threshold: int, hint: array{price: int, extra: int}|null}
     */
    public function display(array $counts, ?array $hint = null): array
    {
        $show = fn (int $n) => $n >= self::THRESHOLD ? $n : null;

        return [
            'count' => $show($counts['total']),
            'strong' => $show($counts['strong']),
            'partial' => $show($counts['partial']),
            'threshold' => self::THRESHOLD,
            'hint' => $hint,
        ];
    }

    /**
     * @return array{count: int|null, strong: int|null, partial: int|null, threshold: int, hint: array{price: int, extra: int}|null}
     */
    public function forDisplay(Suburb $suburb, PropertyType $type, ?int $bedrooms, ?int $price): array
    {
        $probe = $this->probe($suburb, $type, $bedrooms, $price);
        $counts = $this->count($probe);

        return $this->display($counts, $this->hint($probe, $counts));
    }

    /**
     * @return array{count: int|null, strong: int|null, partial: int|null, threshold: int, hint: array{price: int, extra: int}|null}
     */
    public function listingDisplay(Listing $listing): array
    {
        $probe = $listing->replicate();
        $probe->status = ListingStatus::Active;
        $counts = $this->count($probe);

        return $this->display($counts, $this->hint($probe, $counts));
    }

    /**
     * "6 more buyers match if the price guide starts at $1.2m": tries a starting price 5% and 10%
     * lower and reports the first that reaches at least three more buyers.
     *
     * @param  array{strong: int, partial: int, total: int}  $counts
     * @return array{price: int, extra: int}|null
     */
    public function hint(Listing $probe, array $counts): ?array
    {
        $price = $probe->price_min ?? $probe->price_max;
        if ($price === null || $price <= 0) {
            return null;
        }
        foreach (self::HINT_STEPS as $step) {
            $lower = $this->round((int) ($price * $step));
            $trial = $probe->replicate();
            $trial->price_min = $lower;
            $trial->price_max = $probe->price_max !== null ? max($lower, (int) ($probe->price_max * $step)) : $lower;
            $extra = $this->count($trial)['total'] - $counts['total'];
            if ($extra >= self::THRESHOLD) {
                return ['price' => $lower, 'extra' => $extra];
            }
        }

        return null;
    }

    /**
     * How many buyers are looking in a suburb at all (suburb pages), once per buyer.
     */
    public function suburbBuyers(Suburb $suburb): int
    {
        $searchers = DB::table('buyer_search_suburb')
            ->join('buyer_searches', 'buyer_searches.id', '=', 'buyer_search_suburb.buyer_search_id')
            ->where('buyer_search_suburb.suburb_id', $suburb->id)
            ->whereNotNull('buyer_searches.confirmed_at')
            ->whereNull('buyer_searches.stopped_at')
            ->distinct()
            ->pluck('buyer_searches.user_id')
            ->map(fn ($id) => 'user:'.$id);
        $briefs = BuyerBrief::query()->visible()->whereHas('suburbs', fn ($q) => $q->where('suburbs.id', $suburb->id))->get(['id', 'user_id', 'posted_as'])
            ->map(fn (BuyerBrief $b) => $b->posted_as === 'agent' ? 'brief:'.$b->id : 'user:'.$b->user_id);

        return $searchers->merge($briefs)->unique()->count();
    }

    /**
     * @return array{strong: int, partial: int, total: int}
     */
    private function count(Listing $probe): array
    {
        $best = [];
        foreach ($this->matcher->fresh()->matchAll($probe, $this->matcher->candidates($probe, false), false) as ['search' => $search, 'match' => $match]) {
            /** @var BuyerSearch $search */
            $best['user:'.$search->user_id] = max($best['user:'.$search->user_id] ?? 0, $match->score);
        }
        // Buyer-wanted briefs count too (Sprint 9.5), once per buyer; a buyer's agent's brief is
        // one client each.
        foreach ($this->briefs($probe) as $brief) {
            $match = $this->matcher->match($brief->asSearch(), $probe, false);
            if ($match !== null) {
                $key = $brief->posted_as === 'agent' ? 'brief:'.$brief->id : 'user:'.$brief->user_id;
                $best[$key] = max($best[$key] ?? 0, $match->score);
            }
        }
        $strong = count(array_filter($best, fn (int $score) => $score >= self::STRONG));

        return ['strong' => $strong, 'partial' => count($best) - $strong, 'total' => count($best)];
    }

    /**
     * Live briefs that include a suburb near the home.
     *
     * @return iterable<BuyerBrief>
     */
    private function briefs(Listing $probe): iterable
    {
        $suburb = $this->matcher->listingSuburb($probe);
        if ($suburb === null) {
            return [];
        }
        $ids = app(NearbySuburbs::class)->ids($suburb, (float) config('buyers.nearby_km', 5));

        return BuyerBrief::query()->visible()->whereHas('suburbs', fn ($q) => $q->whereIn('suburbs.id', $ids))->with('suburbs')->get();
    }

    private function probe(Suburb $suburb, PropertyType $type, ?int $bedrooms, ?int $price): Listing
    {
        $probe = new Listing;
        $probe->forceFill([
            'listing_type' => ListingType::Sale,
            'status' => ListingStatus::Active,
            'property_type' => match ($type) {
                PropertyType::House => 'house',
                PropertyType::Unit => 'unit',
                PropertyType::Townhouse => 'townhouse',
                PropertyType::Land => 'residential_land',
            },
            'suburb_id' => $suburb->id,
            'suburb_name' => $suburb->name,
            'postcode' => $suburb->postcode,
            'state' => $suburb->state,
            'latitude' => $suburb->latitude,
            'longitude' => $suburb->longitude,
            'bedrooms' => $bedrooms,
            'price_min' => $price,
            'price_max' => $price,
            'features' => [],
        ]);

        return $probe;
    }

    private function round(int $price): int
    {
        $unit = $price >= 1_000_000 ? 50_000 : 10_000;

        return (int) (round($price / $unit) * $unit);
    }
}
