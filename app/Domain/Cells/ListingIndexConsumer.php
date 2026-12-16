<?php

namespace App\Domain\Cells;

use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Keeps this cell's listings in the platform-wide index (Sprint 49.5). On once CELL_GLOBAL_INDEX=true. */
class ListingIndexConsumer implements OutboxConsumer
{
    public function __construct(private readonly ListingIndex $index) {}

    public function key(): string
    {
        return 'cells.listing_index';
    }

    public function wants(OutboxEvent $event): bool
    {
        return ListingIndex::enabled() && $event->aggregate_type === 'listing';
    }

    public function handle(OutboxEvent $event): void
    {
        $listing = Listing::acrossAgencies()->find($event->aggregate_id);
        $listing === null ? $this->index->forget((int) $event->aggregate_id) : $this->index->put($listing);
    }
}
