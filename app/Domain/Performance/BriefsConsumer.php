<?php

namespace App\Domain\Performance;

use App\Domain\Performance\Jobs\GenerateLeadBrief;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** A lead was given to an agent: write their brief (Sprint 33.7). */
class BriefsConsumer implements OutboxConsumer
{
    public function key(): string
    {
        return 'lead-briefs';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->event_type === 'lead.assigned' && in_array($event->payload['type'] ?? null, ['conversation', 'deal'], true);
    }

    public function handle(OutboxEvent $event): void
    {
        $type = (string) ($event->payload['type'] ?? '');
        $id = (int) ($event->payload['id'] ?? 0);
        if ($id > 0) {
            // A minute later, so the enquiry's own message is stored first.
            GenerateLeadBrief::dispatch($type, $id)->delay(now()->addMinute());
        }
    }
}
