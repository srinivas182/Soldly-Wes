<?php

namespace App\Domain\Buyer;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/**
 * Turns listing changes into buyer alerts: a listing going live (new, or back on the market) is
 * matched against saved searches; price, inspection and status changes go to buyers who saved
 * the home. Idempotent: each search hears about each home once, and saved-home alerts only fire
 * when the price or status really changed.
 */
class AlertsConsumer implements OutboxConsumer
{
    private const LIVE_FROM = ['draft', 'pending_approval', 'off_market', 'withdrawn', 'under_offer'];

    private const PRICE_FIELDS = ['price_display', 'price_min', 'price_max', 'price_mode', 'show_price'];

    public function __construct(private readonly Alerts $alerts) {}

    public function key(): string
    {
        return 'buyer-alerts';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing'
            && in_array($event->event_type, ['listing.created', 'listing.status_changed', 'listing.updated', 'listing.inspections_changed'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $listing = Listing::acrossAgencies()->find((int) $event->aggregate_id);
        if ($listing === null) {
            return;
        }
        $payload = (array) $event->payload;

        switch ($event->event_type) {
            case 'listing.created':
                $this->alerts->listingLive($listing);
                break;
            case 'listing.status_changed':
                if ($listing->status === ListingStatus::Active && in_array($payload['from'] ?? null, self::LIVE_FROM, true)) {
                    $this->alerts->listingLive($listing);
                }
                $this->alerts->savedHomeChanged($listing, 'status');
                break;
            case 'listing.updated':
                if (array_intersect((array) ($payload['fields'] ?? []), self::PRICE_FIELDS) !== []) {
                    $this->alerts->savedHomeChanged($listing, 'price');
                }
                break;
            case 'listing.inspections_changed':
                if (($payload['action'] ?? null) === 'created' && $listing->status === ListingStatus::Active) {
                    $this->alerts->savedHomeChanged($listing, 'inspection');
                }
                break;
        }
    }
}
