<?php

namespace App\Domain\Buyer\Matching;

use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\MatchScore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Rescores a listing or a saved search when it changes, so demand figures stay current. */
class MatchingConsumer implements OutboxConsumer
{
    public function __construct(private readonly MatchScores $scores) {}

    public function key(): string
    {
        return 'matching';
    }

    public function wants(OutboxEvent $event): bool
    {
        return ($event->aggregate_type === 'listing' && in_array($event->event_type, ['listing.created', 'listing.updated', 'listing.status_changed', 'listing.deleted', 'listing.restored'], true))
            || ($event->aggregate_type === 'buyer_search' && $event->event_type === 'buyer.search_saved');
    }

    public function handle(OutboxEvent $event): void
    {
        if ($event->aggregate_type === 'buyer_search') {
            $search = BuyerSearch::query()->find($event->aggregate_id);
            if ($search === null) {
                MatchScore::query()->where('buyer_search_id', $event->aggregate_id)->delete();

                return;
            }
            $this->scores->refreshSearch($search);

            return;
        }

        $listing = Listing::acrossAgencies()->withTrashed()->find($event->aggregate_id);
        if ($listing === null) {
            MatchScore::query()->where('listing_id', $event->aggregate_id)->delete();

            return;
        }
        $this->scores->refreshListing($listing);
    }
}
