<?php

namespace App\Domain\Syndication\Consumers;

use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;

/**
 * Queues a listing on every portal it is selected for whenever the listing changes.
 * The portal senders (Sprint 1) pick up queued states and send them.
 *
 * Safe to repeat: queueing an already-queued state changes nothing.
 */
class SyndicationConsumer implements OutboxConsumer
{
    public function key(): string
    {
        return 'syndication';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing';
    }

    public function handle(OutboxEvent $event): void
    {
        ListingPortalState::query()
            ->where('listing_id', $event->aggregate_id)
            ->whereNotIn('status', [PortalListingStatus::NotSelected->value, PortalListingStatus::Queued->value])
            ->update([
                'status' => PortalListingStatus::Queued->value,
                'attempts' => 0,
                'updated_at' => now(),
            ]);
    }
}
