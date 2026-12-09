<?php

namespace App\Domain\Shared\Outbox;

use App\Jobs\DispatchOutbox;
use Illuminate\Support\Facades\DB;

/**
 * Records outbox events and their deliveries. Call record() inside the transaction that saves
 * the change, so the event exists exactly when the change does.
 */
class Outbox
{
    /** @var list<OutboxConsumer>|null */
    private ?array $consumers = null;

    /** The only consumers that see events from developer sandboxes. */
    public const SANDBOX_CONSUMERS = ['webhooks'];

    /** @var array<int, bool> */
    private array $sandboxAgencies = [];

    private function isSandbox(?int $agencyId): bool
    {
        if ($agencyId === null) {
            return false;
        }

        return $this->sandboxAgencies[$agencyId] ??= (bool) DB::table('agencies')->where('id', $agencyId)->value('is_sandbox');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(string $aggregateType, int $aggregateId, string $eventType, array $payload = [], ?int $agencyId = null): OutboxEvent
    {
        return DB::transaction(function () use ($aggregateType, $aggregateId, $eventType, $payload, $agencyId): OutboxEvent {
            $version = (int) OutboxEvent::query()
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->max('version') + 1;

            $event = OutboxEvent::query()->create([
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'agency_id' => $agencyId,
                'event_type' => $eventType,
                'payload' => $payload === [] ? null : $payload,
                'version' => $version,
                'occurred_at' => now(),
            ]);

            $rows = [];
            $sandbox = $this->isSandbox($agencyId);
            foreach ($this->consumers() as $consumer) {
                // A developer sandbox (Sprint 13.1) only feeds partners' webhooks: never portals,
                // buyer alerts, matching, campaigns or reports.
                if ($sandbox && ! in_array($consumer->key(), self::SANDBOX_CONSUMERS, true)) {
                    continue;
                }
                if ($consumer->wants($event)) {
                    $rows[] = [
                        'outbox_event_id' => $event->id,
                        'consumer' => $consumer->key(),
                        'aggregate_key' => "{$aggregateType}:{$aggregateId}",
                        'status' => OutboxDelivery::PENDING,
                        'attempts' => 0,
                        'available_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            if ($rows !== []) {
                OutboxDelivery::query()->insert($rows);
                DispatchOutbox::dispatch()->afterCommit();
            }

            return $event;
        });
    }

    /**
     * @return list<OutboxConsumer>
     */
    public function consumers(): array
    {
        if ($this->consumers !== null) {
            return $this->consumers;
        }

        $consumers = [];

        /** @var list<class-string<OutboxConsumer>> $classes */
        $classes = (array) config('outbox.consumers', []);

        foreach ($classes as $class) {
            $consumers[] = app($class);
        }

        return $this->consumers = $consumers;
    }

    public function consumer(string $key): ?OutboxConsumer
    {
        foreach ($this->consumers() as $consumer) {
            if ($consumer->key() === $key) {
                return $consumer;
            }
        }

        return null;
    }

    /** Forget resolved consumers (tests change config). */
    public function flush(): void
    {
        $this->consumers = null;
    }
}
