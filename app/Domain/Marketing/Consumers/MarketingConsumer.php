<?php

namespace App\Domain\Marketing\Consumers;

use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/**
 * Keeps brochures, signboard artwork and social images up to date: any listing change queues
 * a remake a minute later, so a burst of edits makes one set of pieces.
 */
class MarketingConsumer implements OutboxConsumer
{
    public function key(): string
    {
        return 'marketing';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'listing';
    }

    public function handle(OutboxEvent $event): void
    {
        RegenerateMarketingAssets::dispatch((int) $event->aggregate_id)->delay(now()->addMinute());
    }
}
