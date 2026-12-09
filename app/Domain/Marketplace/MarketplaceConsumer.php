<?php

namespace App\Domain\Marketplace;

use App\Domain\Esign\Models\Envelope;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** A signed (or declined) task agreement books (or cancels) its Get Help task. */
class MarketplaceConsumer implements OutboxConsumer
{
    public function __construct(private readonly HelpBookings $bookings) {}

    public function key(): string
    {
        return 'marketplace';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'envelope' && in_array($event->event_type, ['envelope.completed', 'envelope.declined', 'envelope.voided'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $envelope = Envelope::query()->find($event->aggregate_id);
        if ($envelope !== null) {
            $this->bookings->envelopeFinished($envelope);
        }
    }
}
