<?php

namespace App\Domain\Sale;

use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Opens the sale when an offer is accepted, and closes it when the sale falls through. */
class SaleConsumer implements OutboxConsumer
{
    public function __construct(private readonly Sales $sales) {}

    public function key(): string
    {
        return 'sales';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'offer' && in_array($event->event_type, ['offer.accepted', 'offer.fell_through'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $offer = Offer::query()->find($event->aggregate_id);
        if ($offer === null) {
            return;
        }
        if ($event->event_type === 'offer.accepted' && $offer->status === 'accepted') {
            $this->sales->open($offer);
        } elseif ($event->event_type === 'offer.fell_through') {
            $this->sales->fellThrough($offer);
        }
    }
}
