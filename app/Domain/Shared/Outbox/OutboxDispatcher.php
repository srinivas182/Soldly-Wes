<?php

namespace App\Domain\Shared\Outbox;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hands pending deliveries to their consumers.
 *
 * - Claims each delivery atomically, so two workers never handle the same one.
 * - Keeps order per record: a consumer never gets a newer event for a listing while an older
 *   one for that listing is still pending, processing or failed.
 * - Retries with back-off; marks the delivery failed after the last attempt.
 */
class OutboxDispatcher
{
    public function __construct(private readonly Outbox $outbox) {}

    /**
     * @return array{done: int, retried: int, failed: int, waiting: int}
     */
    public function run(?int $limit = null): array
    {
        $limit ??= (int) config('outbox.batch_size', 200);
        $result = ['done' => 0, 'retried' => 0, 'failed' => 0, 'waiting' => 0];

        $candidates = OutboxDelivery::query()
            ->where('status', OutboxDelivery::PENDING)
            ->where('available_at', '<=', now())
            ->orderBy('outbox_event_id')
            ->limit($limit)
            ->get();

        foreach ($candidates as $delivery) {
            if ($this->hasEarlierUnfinished($delivery)) {
                $result['waiting']++;

                continue;
            }

            if (! $this->claim($delivery)) {
                continue;
            }

            $outcome = $this->deliver($delivery);
            $result[$outcome]++;
        }

        return $result;
    }

    private function hasEarlierUnfinished(OutboxDelivery $delivery): bool
    {
        return OutboxDelivery::query()
            ->where('consumer', $delivery->consumer)
            ->where('aggregate_key', $delivery->aggregate_key)
            ->where('outbox_event_id', '<', $delivery->outbox_event_id)
            ->whereIn('status', [OutboxDelivery::PENDING, OutboxDelivery::PROCESSING, OutboxDelivery::FAILED])
            ->exists();
    }

    private function claim(OutboxDelivery $delivery): bool
    {
        $claimed = OutboxDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', OutboxDelivery::PENDING)
            ->update(['status' => OutboxDelivery::PROCESSING, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return false;
        }

        // Keep the in-memory copy in step with the row we just claimed.
        $delivery->status = OutboxDelivery::PROCESSING;
        $delivery->syncOriginalAttribute('status');

        return true;
    }

    /**
     * @return 'done'|'retried'|'failed'
     */
    private function deliver(OutboxDelivery $delivery): string
    {
        $consumer = $this->outbox->consumer($delivery->consumer);
        $event = $delivery->event;
        $attempts = $delivery->attempts + 1;

        try {
            if ($consumer === null) {
                throw new \RuntimeException("No consumer is registered as [{$delivery->consumer}].");
            }

            if ($event === null) {
                throw new \RuntimeException('The outbox event no longer exists.');
            }

            DB::transaction(fn () => $consumer->handle($event));

            $delivery->forceFill([
                'status' => OutboxDelivery::DONE,
                'attempts' => $attempts,
                'processed_at' => now(),
                'last_error' => null,
            ])->save();

            return 'done';
        } catch (Throwable $exception) {
            $failed = $attempts >= (int) config('outbox.max_attempts', 8);

            $delivery->forceFill([
                'status' => $failed ? OutboxDelivery::FAILED : OutboxDelivery::PENDING,
                'attempts' => $attempts,
                'available_at' => now()->addMinutes($this->backoff($attempts)),
                'last_error' => Str::limit($exception::class.': '.$exception->getMessage(), 1000),
            ])->save();

            report($exception);

            return $failed ? 'failed' : 'retried';
        }
    }

    private function backoff(int $attempts): int
    {
        /** @var list<int> $steps */
        $steps = (array) config('outbox.backoff_minutes', [1, 5, 15, 60]);

        if ($steps === []) {
            return 1;
        }

        return (int) ($steps[min($attempts, count($steps)) - 1] ?? end($steps));
    }

    /** Put failed deliveries back in the queue (after the cause has been fixed). */
    public function retryFailed(?string $consumer = null): int
    {
        return OutboxDelivery::query()
            ->where('status', OutboxDelivery::FAILED)
            ->when($consumer !== null, fn ($query) => $query->where('consumer', $consumer))
            ->update([
                'status' => OutboxDelivery::PENDING,
                'attempts' => 0,
                'available_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /** Deliveries stuck in processing (a worker died) go back to pending. */
    public function releaseStale(int $minutes = 15): int
    {
        return OutboxDelivery::query()
            ->where('status', OutboxDelivery::PROCESSING)
            ->where('updated_at', '<', now()->subMinutes($minutes))
            ->update(['status' => OutboxDelivery::PENDING, 'available_at' => now(), 'updated_at' => now()]);
    }
}
