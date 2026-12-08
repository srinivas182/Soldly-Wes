<?php

namespace App\Console\Commands;

use App\Domain\Shared\Outbox\OutboxDispatcher;
use Illuminate\Console\Command;

/**
 * Safety sweep for outbox deliveries (scheduled every minute). Most deliveries are handled
 * moments after the change by the DispatchOutbox job; this catches anything left behind.
 */
class DispatchOutboxCommand extends Command
{
    protected $signature = 'soldly:outbox:dispatch {--retry-failed : Put failed deliveries back in the queue first} {--consumer= : Limit --retry-failed to one consumer}';

    protected $description = 'Deliver pending outbox events to their consumers';

    public function handle(OutboxDispatcher $dispatcher): int
    {
        $released = $dispatcher->releaseStale();

        if ($this->option('retry-failed')) {
            $consumer = $this->option('consumer');
            $count = $dispatcher->retryFailed(is_string($consumer) ? $consumer : null);
            $this->info("Re-queued {$count} failed deliveries.");
        }

        $result = $dispatcher->run();

        $this->info(sprintf(
            'Delivered %d, will retry %d, failed %d, waiting on earlier events %d, released %d stuck.',
            $result['done'],
            $result['retried'],
            $result['failed'],
            $result['waiting'],
            $released,
        ));

        return self::SUCCESS;
    }
}
