<?php

namespace App\Domain\Campaigns;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/**
 * Listing moments become campaigns (Sprint 12.5): live, a new price, a new open home, under offer
 * and sold. Campaigns are made once per moment, so running twice changes nothing.
 */
class CampaignsConsumer implements OutboxConsumer
{
    private const LIVE_FROM = ['draft', 'pending_approval', 'off_market', 'withdrawn'];

    private const PRICE_FIELDS = ['price_display', 'price_min', 'price_max', 'price_mode', 'show_price'];

    public function __construct(private readonly Campaigns $campaigns) {}

    public function key(): string
    {
        return 'campaigns';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing'
            && in_array($event->event_type, ['listing.status_changed', 'listing.updated', 'listing.inspections_changed'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $listing = Listing::acrossAgencies()->find((int) $event->aggregate_id);
        if ($listing === null || $listing->agency_id === null) {
            return;
        }
        $payload = (array) $event->payload;
        $moment = match ($event->event_type) {
            'listing.status_changed' => match (true) {
                $listing->status === ListingStatus::Active && in_array($payload['from'] ?? null, self::LIVE_FROM, true) => 'just_listed',
                $listing->status === ListingStatus::UnderOffer => 'under_offer',
                $listing->status === ListingStatus::Sold => 'sold',
                default => null,
            },
            'listing.updated' => $listing->status === ListingStatus::Active && array_intersect((array) ($payload['fields'] ?? []), self::PRICE_FIELDS) !== [] ? 'price_update' : null,
            default => ($payload['action'] ?? null) === 'created' && $listing->status === ListingStatus::Active ? 'open_home' : null,
        };
        if ($moment !== null) {
            $this->campaigns->happened($listing, $moment);
        }
    }
}
