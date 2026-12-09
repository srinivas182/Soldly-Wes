<?php

namespace App\Domain\Api\Webhooks;

use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** Queues a signed webhook to every partner endpoint that wants this listing event. */
class WebhookConsumer implements OutboxConsumer
{
    public function __construct(private readonly Webhooks $webhooks) {}

    public function key(): string
    {
        return 'webhooks';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing';
    }

    public function handle(OutboxEvent $event): void
    {
        $this->webhooks->queue($event);
    }
}
