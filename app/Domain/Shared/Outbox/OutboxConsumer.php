<?php

namespace App\Domain\Shared\Outbox;

/**
 * Something that reacts to outbox events (portal publishing, matching, notifications …).
 *
 * Delivery is at least once: handle() may be called again for the same event after a crash,
 * so it must be safe to repeat. Throw to have the delivery retried later.
 */
interface OutboxConsumer
{
    /** A short, stable name stored on each delivery, e.g. "syndication". */
    public function key(): string;

    public function wants(OutboxEvent $event): bool;

    public function handle(OutboxEvent $event): void;
}
