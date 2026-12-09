<?php

namespace App\Domain\Offer;

use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/**
 * Side effects of offers, after the fact: passing each offer to the vendor (agency listings), telling
 * earlier buyers about a new offer, and lapsing open offers when a listing is sold or withdrawn.
 */
class OfferConsumer implements OutboxConsumer
{
    public function __construct(private readonly OfferRoom $room) {}

    public function key(): string
    {
        return 'offers';
    }

    public function wants(OutboxEvent $event): bool
    {
        if ($event->aggregate_type === 'offer') {
            return in_array($event->event_type, ['offer.submitted', 'offer.updated', 'offer.confirmed'], true);
        }

        return $event->event_type === 'listing.status_changed' && in_array($event->payload['to'] ?? null, ['sold', 'leased', 'withdrawn', 'off_market', 'archived'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        if ($event->aggregate_type === 'listing') {
            $listing = Listing::acrossAgencies()->withTrashed()->find($event->aggregate_id);
            if ($listing !== null) {
                $this->room->lapseOpenOffers($listing, ($event->payload['to'] ?? '') === 'sold' ? 'The property has sold, so your offer has lapsed. Thanks for your interest.' : 'The property is no longer for sale, so your offer has lapsed.');
            }

            return;
        }
        $offer = Offer::query()->with(['listing', 'current', 'contact'])->find($event->aggregate_id);
        if ($offer === null || ! $offer->isOpen()) {
            return;
        }
        $this->room->passToVendor($offer);
        $isNew = $event->event_type === 'offer.confirmed' || ($event->event_type === 'offer.submitted' && $offer->source === 'web');
        if ($isNew) {
            $this->room->tellEarlierBuyers($offer);
        }
    }
}
