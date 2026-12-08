<?php

namespace Tests\Feature\Outbox;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Shared\Outbox\OutboxConsumer;
use App\Domain\Shared\Outbox\OutboxDelivery;
use App\Domain\Shared\Outbox\OutboxDispatcher;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Syndication\Consumers\SyndicationConsumer;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Jobs\DispatchOutbox;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Test consumer that records what it handled and can be told to fail. */
class RecordingConsumer implements OutboxConsumer
{
    /** @var list<string> */
    public static array $handled = [];

    public static int $failuresLeft = 0;

    public function key(): string
    {
        return 'recording';
    }

    public function wants(OutboxEvent $event): bool
    {
        return true;
    }

    public function handle(OutboxEvent $event): void
    {
        if (self::$failuresLeft > 0) {
            self::$failuresLeft--;

            throw new \RuntimeException('Portal is down');
        }

        self::$handled[] = "{$event->aggregate_id}:{$event->version}:{$event->event_type}";
    }
}

class OutboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep deliveries pending so the dispatcher can be driven step by step.
        Queue::fake();
        RecordingConsumer::$handled = [];
        RecordingConsumer::$failuresLeft = 0;
        config(['outbox.consumers' => [SyndicationConsumer::class, RecordingConsumer::class]]);
        app(Outbox::class)->flush();
    }

    /**
     * @return list<string>
     */
    private function eventTypes(Listing $listing): array
    {
        return OutboxEvent::query()->where('aggregate_id', $listing->id)->orderBy('version')->pluck('event_type')->all();
    }

    public function test_listing_changes_write_events_with_increasing_versions(): void
    {
        $listing = Listing::factory()->create();
        $listing->update(['headline' => 'Better headline']);
        $listing->moveTo(ListingStatus::Active);
        $listing->delete();
        $listing->restore();

        $this->assertSame(
            ['listing.created', 'listing.updated', 'listing.status_changed', 'listing.deleted', 'listing.restored'],
            $this->eventTypes($listing),
        );
        $this->assertSame([1, 2, 3, 4, 5], OutboxEvent::query()->orderBy('version')->pluck('version')->all());

        $status = OutboxEvent::query()->where('event_type', 'listing.status_changed')->firstOrFail();
        $this->assertSame('draft', $status->payload['from'] ?? null);
        $this->assertSame('active', $status->payload['to'] ?? null);

        $updated = OutboxEvent::query()->where('event_type', 'listing.updated')->firstOrFail();
        $this->assertSame(['headline'], $updated->payload['fields'] ?? null);
    }

    public function test_saving_without_changes_writes_no_event(): void
    {
        $listing = Listing::factory()->create();
        $listing->save();

        $this->assertSame(['listing.created'], $this->eventTypes($listing));
    }

    public function test_event_and_change_are_saved_together_or_not_at_all(): void
    {
        $listing = Listing::factory()->create(['headline' => 'Original']);

        try {
            DB::transaction(function () use ($listing): void {
                $listing->update(['headline' => 'Rolled back']);

                throw new \RuntimeException('Something failed after the save');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame('Original', $listing->refresh()->headline);
        $this->assertSame(['listing.created'], $this->eventTypes($listing));
    }

    public function test_media_and_inspection_changes_are_events_on_the_listing(): void
    {
        $agency = Agency::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => $agency->id]);

        $listing->media()->create(['type' => MediaType::Photo, 'url' => 'https://cdn.example.com/1.jpg']);
        $listing->inspections()->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]);

        $this->assertSame(['listing.created', 'listing.media_changed', 'listing.inspections_changed'], $this->eventTypes($listing));
        $this->assertSame($agency->id, OutboxEvent::query()->where('event_type', 'listing.media_changed')->value('agency_id'));
    }

    public function test_each_consumer_gets_one_delivery_and_a_dispatch_job_is_queued(): void
    {
        Listing::factory()->create();

        $this->assertSame(['recording', 'syndication'], OutboxDelivery::query()->orderBy('consumer')->pluck('consumer')->all());
        Queue::assertPushed(DispatchOutbox::class);
    }

    public function test_dispatcher_delivers_in_order(): void
    {
        $listing = Listing::factory()->create();
        $listing->update(['headline' => 'Two']);

        $result = app(OutboxDispatcher::class)->run();

        $this->assertSame(4, $result['done']);
        $this->assertSame(["{$listing->id}:1:listing.created", "{$listing->id}:2:listing.updated"], RecordingConsumer::$handled);
        $this->assertSame(0, OutboxDelivery::query()->where('status', '!=', OutboxDelivery::DONE)->count());
    }

    public function test_failed_delivery_is_retried_later_and_blocks_newer_events_for_that_listing(): void
    {
        RecordingConsumer::$failuresLeft = 1;
        $listing = Listing::factory()->create();
        $listing->update(['headline' => 'Two']);
        $other = Listing::factory()->create();

        $first = app(OutboxDispatcher::class)->run();

        $this->assertSame(1, $first['retried']);
        $this->assertGreaterThanOrEqual(1, $first['waiting']);
        $this->assertSame(["{$other->id}:1:listing.created"], RecordingConsumer::$handled);

        $delivery = OutboxDelivery::query()->where('consumer', 'recording')->orderBy('outbox_event_id')->firstOrFail();
        $this->assertSame(OutboxDelivery::PENDING, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertStringContainsString('Portal is down', (string) $delivery->last_error);
        $this->assertTrue($delivery->available_at->isFuture());

        $this->travel(2)->minutes();
        app(OutboxDispatcher::class)->run();

        $this->assertSame([
            "{$other->id}:1:listing.created",
            "{$listing->id}:1:listing.created",
            "{$listing->id}:2:listing.updated",
        ], RecordingConsumer::$handled);
    }

    public function test_delivery_fails_after_the_last_attempt_and_can_be_retried(): void
    {
        config(['outbox.max_attempts' => 2, 'outbox.backoff_minutes' => [1]]);
        RecordingConsumer::$failuresLeft = 5;
        Listing::factory()->create();

        app(OutboxDispatcher::class)->run();
        $this->travel(2)->minutes();
        $result = app(OutboxDispatcher::class)->run();

        $this->assertSame(1, $result['failed']);
        $this->assertSame(OutboxDelivery::FAILED, OutboxDelivery::query()->where('consumer', 'recording')->value('status'));

        RecordingConsumer::$failuresLeft = 0;
        $this->artisan('soldly:outbox:dispatch', ['--retry-failed' => true, '--consumer' => 'recording'])
            ->expectsOutputToContain('Re-queued 1 failed deliveries.')
            ->assertSuccessful();

        $this->assertSame(OutboxDelivery::DONE, OutboxDelivery::query()->where('consumer', 'recording')->value('status'));
    }

    public function test_a_delivery_is_only_claimed_once(): void
    {
        Listing::factory()->create();
        $delivery = OutboxDelivery::query()->where('consumer', 'recording')->firstOrFail();
        $delivery->update(['status' => OutboxDelivery::PROCESSING]);

        app(OutboxDispatcher::class)->run();

        $this->assertSame([], RecordingConsumer::$handled);
    }

    public function test_stuck_deliveries_are_released(): void
    {
        Listing::factory()->create();
        OutboxDelivery::query()->update(['status' => OutboxDelivery::PROCESSING, 'updated_at' => now()->subHour()]);

        $this->assertSame(2, app(OutboxDispatcher::class)->releaseStale());
        $this->assertSame(2, OutboxDelivery::query()->where('status', OutboxDelivery::PENDING)->count());
    }

    public function test_syndication_queues_the_listing_on_selected_portals_only(): void
    {
        $this->seed(PortalSeeder::class);
        $listing = Listing::factory()->active()->create();
        $rea = Portal::query()->where('key', 'rea')->firstOrFail();
        $domain = Portal::query()->where('key', 'domain')->firstOrFail();
        $homely = Portal::query()->where('key', 'homely')->firstOrFail();

        ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => $rea->id, 'status' => PortalListingStatus::Live, 'attempts' => 3]);
        ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => $domain->id, 'status' => PortalListingStatus::Rejected]);
        ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => $homely->id, 'status' => PortalListingStatus::NotSelected]);

        $listing->update(['price_display' => 'Offers over $1,000,000']);
        app(OutboxDispatcher::class)->run();

        $states = ListingPortalState::query()->with('portal')->get()->mapWithKeys(fn (ListingPortalState $s) => [$s->portal?->key => $s->status]);
        $this->assertSame(PortalListingStatus::Queued, $states['rea']);
        $this->assertSame(PortalListingStatus::Queued, $states['domain']);
        $this->assertSame(PortalListingStatus::NotSelected, $states['homely']);
        $this->assertSame(0, ListingPortalState::query()->where('portal_id', $rea->id)->value('attempts'));
    }

    public function test_prune_keeps_recent_and_undelivered_events(): void
    {
        $old = Listing::factory()->create();
        app(OutboxDispatcher::class)->run();
        OutboxEvent::query()->update(['occurred_at' => now()->subDays(40)]);

        $undelivered = Listing::factory()->create();
        OutboxEvent::query()->where('aggregate_id', $undelivered->id)->update(['occurred_at' => now()->subDays(40)]);
        Listing::factory()->create();

        $this->artisan('soldly:outbox:prune')->expectsOutputToContain('Deleted 1 outbox events')->assertSuccessful();

        $this->assertFalse(OutboxEvent::query()->where('aggregate_id', $old->id)->exists());
        $this->assertTrue(OutboxEvent::query()->where('aggregate_id', $undelivered->id)->exists());
        $this->assertSame(2, OutboxEvent::query()->count());
    }

    public function test_dispatch_command_reports_what_it_did(): void
    {
        Listing::factory()->create();

        $this->artisan('soldly:outbox:dispatch')->expectsOutputToContain('Delivered 2')->assertSuccessful();
    }
}
