<?php

namespace App\Domain\Marketplace;

use App\Domain\Authorities\Authorities;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Marketplace and pipeline reactions: signed agreements book tasks or move listings; listing changes move signboards and prospects. */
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
            || ($event->aggregate_type === 'listing' && $event->event_type === 'listing.status_changed')
            || ($event->aggregate_type === 'sale' && $event->event_type === 'sale.settled');
    }

    public function handle(OutboxEvent $event): void
    {
        if ($event->aggregate_type === 'sale') {
            app(Pipeline::class)->settled((int) ($event->payload['listing_id'] ?? 0));

            return;
        }
        if ($event->aggregate_type === 'listing') {
            $to = (string) ($event->payload['to'] ?? '');
            $listing = Listing::acrossAgencies()->find($event->aggregate_id);
            if ($listing !== null && in_array($to, ['sold', 'leased', 'withdrawn', 'off_market', 'archived'], true)) {
                $this->work->listingClosed($listing);
            }
            if ($listing !== null && $to === 'sold') {
                $this->moves->sold($listing);
            }
            // Sprint 11.2: the prospect linked to the listing moves along with it.
            if ($listing !== null) {
                app(Pipeline::class)->listingChanged($listing, $to);
            }

            return;
        }
        $envelope = Envelope::query()->find($event->aggregate_id);
        if ($envelope !== null) {
            match ($envelope->kind) {
                'full_service' => $this->moves->envelopeFinished($envelope),
                'agency_agreement' => app(Authorities::class)->envelopeFinished($envelope),
                default => $this->bookings->envelopeFinished($envelope),
            };
        }
    }
}
