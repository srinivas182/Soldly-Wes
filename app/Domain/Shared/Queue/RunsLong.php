<?php

namespace App\Domain\Shared\Queue;

/**
 * For jobs that can run for minutes (videos, imports, newsletters, course building). They go on the
 * "long" queue, whose connection waits an hour before it treats a job as stuck. On the normal
 * connection a job still running after 90 seconds was started again or failed with "attempted too
 * many times" (live log, 19 Dec 2026). Without Redis (tests, local), nothing changes.
 */
trait RunsLong
{
    protected function runLong(): void
    {
        $connection = config('queue.long_connection');
        if (is_string($connection) && $connection !== '') {
            $this->onConnection($connection);
            $this->onQueue('long');
        }
    }
}
