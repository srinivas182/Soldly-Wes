<?php

namespace App\Domain\Api\Webhooks;

use App\Domain\Api\V2\V2Events;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Queues a signed webhook to every partner endpoint that wants this event (listings, enquiries, inspections, agents). */
class WebhookConsumer implements OutboxConsumer
{
    public function __construct(private readonly Webhooks $webhooks) {}

    public function key(): string
    {
        return 'webhooks';
    }

    public function wants(OutboxEvent $event): bool
    {
        return in_array($event->aggregate_type, V2Events::AGGREGATES, true);
    }

    public function handle(OutboxEvent $event): void
    {
        $this->webhooks->queue($event);
    }
}
