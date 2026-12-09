<?php

namespace App\Domain\Buyer\Matching;

use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\MatchScore;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * Keeps match_scores fresh: every live listing against every live saved search. A listing change
 * rescores that listing; a search change rescores that search. Rows go when either ends.
 */
class MatchScores
{
    public function __construct(private readonly ListingMatcher $matcher, private readonly NearbySuburbs $nearby, private readonly Outbox $outbox) {}

    /** Tells the matching consumer that a saved search changed (criteria, suburbs or status). */
    public function searchChanged(BuyerSearch $search): void
    {
        $this->outbox->record('buyer_search', $search->id, 'buyer.search_saved');
    }

    public function refreshListing(Listing $listing): int
    {
        if ($listing->trashed() || $listing->status !== ListingStatus::Active || $listing->listing_type !== ListingType::Sale) {
            MatchScore::query()->where('listing_id', $listing->id)->delete();

            return 0;
        }

        $matches = $this->matcher->fresh()->matchAll($listing, $this->matcher->candidates($listing, false));
        $rows = array_map(fn (array $m) => [
            'listing_id' => $listing->id,
            'buyer_search_id' => $m['search']->id,
            'user_id' => $m['search']->user_id,
            'score' => $m['match']->score,
            'reasons' => json_encode($m['match']->reasons),
            'computed_at' => now(),
        ], $matches);

        DB::transaction(function () use ($listing, $rows): void {
            MatchScore::query()->where('listing_id', $listing->id)->whereNotIn('buyer_search_id', array_column($rows, 'buyer_search_id'))->delete();
            if ($rows !== []) {
                MatchScore::query()->upsert($rows, ['listing_id', 'buyer_search_id'], ['score', 'reasons', 'computed_at', 'user_id']);
            }
        });

        return count($rows);
    }

    public function refreshSearch(BuyerSearch $search): int
    {
        if (! $search->isLive()) {
            MatchScore::query()->where('buyer_search_id', $search->id)->delete();

            return 0;
        }
        $search->load(['suburbs', 'storefront']);
        $suburbIds = [];
        foreach ($search->suburbs as $suburb) {
            array_push($suburbIds, ...$this->nearby->ids($suburb, (float) ($search->radius_km ?: config('buyers.nearby_km', 5))));
        }

        $matcher = $this->matcher->fresh();
        $rows = [];
        Listing::acrossAgencies()->where('is_sandbox', false)->where('status', ListingStatus::Active->value)->where('listing_type', ListingType::Sale->value)
            ->whereIn('suburb_id', array_unique($suburbIds))
            ->each(function (Listing $listing) use ($matcher, $search, &$rows): void {
                $match = $matcher->match($search, $listing);
                if ($match !== null) {
                    $rows[] = ['listing_id' => $listing->id, 'buyer_search_id' => $search->id, 'user_id' => $search->user_id, 'score' => $match->score, 'reasons' => json_encode($match->reasons), 'computed_at' => now()];
                }
            });

        DB::transaction(function () use ($search, $rows): void {
            MatchScore::query()->where('buyer_search_id', $search->id)->whereNotIn('listing_id', array_column($rows, 'listing_id'))->delete();
            if ($rows !== []) {
                MatchScore::query()->upsert($rows, ['listing_id', 'buyer_search_id'], ['score', 'reasons', 'computed_at', 'user_id']);
            }
        });

        return count($rows);
    }
}
