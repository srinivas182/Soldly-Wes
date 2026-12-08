<?php

namespace App\Domain\Marketing\Seo;

use App\Domain\Buyer\MatchedBuyerCounter;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Valuation\Models\SuburbMedian;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Sell privately in <suburb>" pages on Soldly's own storefront. A page is indexed only when it
 * has real content: a current suburb median or enough buyers looking. Thin pages stay
 * `noindex`, so search engines never see thousands of empty pages.
 */
class SuburbPages
{
    public function path(Suburb $suburb): string
    {
        return '/sell-privately/'.strtolower($suburb->state).'/'.$suburb->slug;
    }

    public function latestMedian(Suburb $suburb, string $type = 'house'): ?SuburbMedian
    {
        return SuburbMedian::query()
            ->where('suburb_id', $suburb->id)
            ->where('property_type', $type)
            ->where('period_end', '>=', now()->subMonths((int) config('valuation.median_max_age_months'))->toDateString())
            ->latest('period_end')
            ->first();
    }

    public function buyersLooking(Suburb $suburb): int
    {
        return BuyerSearch::query()->live()
            ->whereHas('suburbs', fn ($q) => $q->where('suburbs.id', $suburb->id))
            ->distinct()
            ->count('user_id');
    }

    public function isIndexable(Suburb $suburb): bool
    {
        return $this->latestMedian($suburb) !== null
            || $this->latestMedian($suburb, 'unit') !== null
            || $this->buyersLooking($suburb) >= MatchedBuyerCounter::THRESHOLD;
    }

    /**
     * @return Collection<int, Suburb>
     */
    public function indexable(): Collection
    {
        $withMedian = SuburbMedian::query()
            ->where('period_end', '>=', now()->subMonths((int) config('valuation.median_max_age_months'))->toDateString())
            ->distinct()
            ->pluck('suburb_id');

        $withBuyers = DB::table('buyer_search_suburb')
            ->join('buyer_searches', 'buyer_searches.id', '=', 'buyer_search_suburb.buyer_search_id')
            ->whereNotNull('buyer_searches.confirmed_at')
            ->whereNull('buyer_searches.stopped_at')
            ->groupBy('buyer_search_suburb.suburb_id')
            ->havingRaw('COUNT(DISTINCT buyer_searches.user_id) >= ?', [MatchedBuyerCounter::THRESHOLD])
            ->pluck('buyer_search_suburb.suburb_id');

        return Suburb::query()->whereIn('id', $withMedian->merge($withBuyers)->unique()->values())->orderBy('state')->orderBy('name')->get();
    }
}
