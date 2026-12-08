<?php

namespace App\Console\Commands;

use App\Domain\Shared\Outbox\OutboxDelivery;
use App\Domain\Shared\Outbox\OutboxEvent;
use Illuminate\Console\Command;

/**
 * Deletes old events whose deliveries are all done. Events still pending or failed are kept.
 */
class PruneOutboxCommand extends Command
{
    protected $signature = 'soldly:outbox:prune {--days= : Keep events newer than this many days (default: config outbox.retention_days)}';

    protected $description = 'Delete fully delivered outbox events older than the retention window';

    public function handle(): int
    {
        $days = is_numeric($this->option('days')) ? (int) $this->option('days') : (int) config('outbox.retention_days', 30);

        $deleted = OutboxEvent::query()
            ->where('occurred_at', '<', now()->subDays($days))
            ->whereDoesntHave('deliveries', fn ($query) => $query->where('status', '!=', OutboxDelivery::DONE))
            ->delete();

        $this->info("Deleted {$deleted} outbox events older than {$days} days.");

        return self::SUCCESS;
    }
}
