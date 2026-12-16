<?php

namespace App\Domain\Billing\PayLater;

use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Tells pay-at-settlement partners when a financed home sells or is withdrawn (Sprint 48.3). */
class PayLaterConsumer implements OutboxConsumer
{
    public function __construct(private readonly PayLater $payLater) {}

    public function key(): string
    {
        return 'pay_later';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing' && $event->event_type === 'listing.status_changed';
    }

    public function handle(OutboxEvent $event): void
    {
        $listing = Listing::acrossAgencies()->find((int) $event->aggregate_id);
        if ($listing !== null) {
            $this->payLater->listingClosed($listing);
        }
    }
}
