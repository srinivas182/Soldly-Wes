<?php

namespace App\Domain\Marketplace;

use App\Domain\Esign\Models\Envelope;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** A signed (or declined) task agreement books (or cancels) its Get Help task; a closed listing has its signboard taken down. */
class MarketplaceConsumer implements OutboxConsumer
{
    public function __construct(private readonly HelpBookings $bookings, private readonly HelpWork $work, private readonly FullServiceMoves $moves) {}

    public function key(): string
    {
        return 'marketplace';
    }

    public function wants(OutboxEvent $event): bool
    {
        return ($event->aggregate_type === 'envelope' && in_array($event->event_type, ['envelope.completed', 'envelope.declined', 'envelope.voided'], true))
            || ($event->aggregate_type === 'listing' && $event->event_type === 'listing.status_changed');
    }

    public function handle(OutboxEvent $event): void
    {
        if ($event->aggregate_type === 'listing') {
            $to = (string) ($event->payload['to'] ?? '');
            $listing = Listing::acrossAgencies()->find($event->aggregate_id);
            if ($listing !== null && in_array($to, ['sold', 'leased', 'withdrawn', 'off_market', 'archived'], true)) {
                $this->work->listingClosed($listing);
            }
            if ($listing !== null && $to === 'sold') {
                $this->moves->sold($listing);
            }

            return;
        }
        $envelope = Envelope::query()->find($event->aggregate_id);
        if ($envelope !== null) {
            $envelope->kind === 'full_service' ? $this->moves->envelopeFinished($envelope) : $this->bookings->envelopeFinished($envelope);
        }
    }
}
