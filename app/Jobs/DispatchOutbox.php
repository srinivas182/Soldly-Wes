<?php

namespace App\Jobs;

use App\Domain\Shared\Outbox\OutboxDispatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Processes pending outbox deliveries right after a change is committed.
 * Unique, so a burst of changes queues one run, not hundreds.
 */
class DispatchOutbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 30;

    public function handle(OutboxDispatcher $dispatcher): void
    {
        $dispatcher->run();
    }
}
