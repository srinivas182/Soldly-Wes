<?php

namespace App\Domain\Seller\SuccessFees;

use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Raises a package's success fee when the listing is marked sold or its sale price is saved (Sprint 15C.4). */
class SuccessFeeConsumer implements OutboxConsumer
{
    public function __construct(private readonly SuccessFees $fees) {}

    public function key(): string
    {
        return 'success_fees';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing' && in_array($event->event_type, ['listing.status_changed', 'listing.updated'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $listing = Listing::acrossAgencies()->find((int) $event->aggregate_id);
        if ($listing !== null) {
            $this->fees->onSold($listing);
        }
    }
}
