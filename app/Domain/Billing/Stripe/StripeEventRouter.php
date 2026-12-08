<?php

namespace App\Domain\Billing\Stripe;

use App\Domain\Billing\Models\StripeEvent;

/**
 * Sends each Stripe event type to the handlers that care about it. Handlers must be safe to
 * run twice (Stripe can send an event more than once).
 */
class StripeEventRouter
{
    /** @var array<string, list<class-string<StripeEventHandler>>> */
    private array $handlers = [];

    /**
     * @param  list<string>  $types
     * @param  class-string<StripeEventHandler>  $handler
     */
    public function on(array $types, string $handler): void
    {
        foreach ($types as $type) {
            $this->handlers[$type][] = $handler;
        }
    }

    public function handle(StripeEvent $event): void
    {
        foreach ($this->handlers[$event->type] ?? [] as $handler) {
            app($handler)->handle($event);
        }
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->handlers);
    }
}
