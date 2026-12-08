<?php

namespace App\Domain\Billing\Jobs;

use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventRouter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Handles one stored Stripe event, at most once successfully, retrying with back-off.
 */
class ProcessStripeEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900, 3600];

    public function __construct(public readonly int $eventId) {}

    public function handle(StripeEventRouter $router): void
    {
        $event = StripeEvent::query()->find($this->eventId);
        if ($event === null || $event->processed_at !== null) {
            return;
        }

        $event->increment('attempts');

        try {
            $router->handle($event);
            $event->forceFill(['processed_at' => now(), 'last_error' => null])->save();
        } catch (Throwable $e) {
            $event->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();

            throw $e;
        }
    }
}
