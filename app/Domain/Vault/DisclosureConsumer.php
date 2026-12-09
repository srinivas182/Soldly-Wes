<?php

namespace App\Domain\Vault;

use App\Domain\Offer\Models\Offer;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/**
 * Documents set to go to every buyer are given to each buyer who makes an offer with a verified
 * mobile (or confirms an offer the seller entered for them).
 */
class DisclosureConsumer implements OutboxConsumer
{
    public function __construct(private readonly Disclosure $disclosure) {}

    public function key(): string
    {
        return 'disclosure';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'offer' && in_array($event->event_type, ['offer.submitted', 'offer.confirmed'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $offer = Offer::query()->with(['listing', 'contact'])->find($event->aggregate_id);
        if ($offer === null || $offer->contact === null || $offer->listing === null) {
            return;
        }
        $verified = $offer->mobile_verified_at !== null || $offer->buyer_confirmed_at !== null;
        if ($verified) {
            $this->disclosure->autoShare($offer->listing, $offer->contact, $offer);
        }
    }
}
