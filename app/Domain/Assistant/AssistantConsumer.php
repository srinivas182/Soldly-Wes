<?php

namespace App\Domain\Assistant;

use App\Domain\Assistant\Jobs\AnswerBuyer;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxEvent;

/** When a buyer writes (enquiry, email, SMS, WhatsApp), the assistant may answer within a minute. */
class AssistantConsumer implements OutboxConsumer
{
    public function key(): string
    {
        return 'assistant';
    }

    public function wants(OutboxEvent $event): bool
    {
        return $event->aggregate_type === 'conversation' && $event->event_type === 'conversation.message_received' && ($event->payload['channel'] ?? null) !== 'chat';
    }

    public function handle(OutboxEvent $event): void
    {
        AnswerBuyer::dispatch($event->aggregate_id);
    }
}
