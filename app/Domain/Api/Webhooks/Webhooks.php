<?php

namespace App\Domain\Api\Webhooks;

use App\Domain\Api\ApiListings;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\PartnerEvents;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Signed webhooks to approved partners: endpoints, queueing listing events for them, replays
 * and test pings. Sending and retries are in WebhookSender.
 */
class Webhooks
{
    public const EVENTS = PartnerEvents::TYPES;

    public function __construct(
        private readonly ApiListings $listings,
        private readonly SafeUrl $safeUrl,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>  $events
     * @return array{endpoint: WebhookEndpoint, secret: string}
     */
    public function create(ApiClient $client, string $url, array $events, ?User $by): array
    {
        if (! in_array('webhooks', $client->scopes, true)) {
            throw ValidationException::withMessages(['url' => 'Allow this partner to receive webhooks first.']);
        }
        if (($problem = $this->safeUrl->problem($url)) !== null) {
            throw ValidationException::withMessages(['url' => $problem]);
        }
        $events = array_values(array_intersect(self::EVENTS, $events));
        if ($events === []) {
            throw ValidationException::withMessages(['events' => 'Choose at least one event.']);
        }
        $secret = 'whsec_'.Str::random(40);
        $endpoint = WebhookEndpoint::query()->create(['api_client_id' => $client->id, 'url' => $url, 'secret' => $secret, 'events' => $events]);
        $this->audit->log('webhook_endpoint.created', $endpoint, [], ['url' => $url, 'events' => $events], $by);

        return ['endpoint' => $endpoint, 'secret' => $secret];
    }

    /** Switch an endpoint off, or back on (which also clears a pause after failures). */
    public function setActive(WebhookEndpoint $endpoint, bool $active, User $by): void
    {
        $endpoint->forceFill($active
            ? ['status' => 'active', 'failing_since' => null, 'paused_at' => null]
            : ['status' => 'off'])->save();
        $this->audit->log($active ? 'webhook_endpoint.enabled' : 'webhook_endpoint.disabled', $endpoint, [], [], $by);
        if ($active) {
            WebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)->where('status', 'failed')
                ->update(['next_attempt_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Send an event again, whatever happened to it before. */
    public function replay(WebhookDelivery $delivery): void
    {
        $delivery->forceFill(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'created_at' => now()])->save();
        DeliverWebhook::dispatch($delivery->id);
    }

    /** A test event so the partner can check its endpoint and signature check. */
    public function ping(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $id = (string) Str::uuid();
        $delivery = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpoint->id,
            'event_id' => $id,
            'event_type' => 'ping',
            'payload' => ['id' => $id, 'type' => 'ping', 'created_at' => now()->toIso8601String(), 'data' => ['message' => 'Webhook test from Soldly']],
            'next_attempt_at' => now(),
        ]);
        app(WebhookSender::class)->send($delivery);

        return $delivery->refresh();
    }

    /** Called by the outbox consumer for every listing event. */
    public function queue(OutboxEvent $event): void
    {
        $listing = Listing::acrossAgencies()->withTrashed()->with('agency')->whereKey($event->aggregate_id)->first();
        if ($listing === null) {
            return;
        }
        $type = PartnerEvents::map($event->event_type, $event->payload ?? [], $listing);
        if ($type === null) {
            return;
        }

        // Paused endpoints keep collecting events, sent when the agency switches them back on.
        $endpoints = WebhookEndpoint::query()->whereIn('status', ['active', 'paused'])->with('client')->get();
        foreach ($endpoints as $endpoint) {
            $client = $endpoint->client;
            if ($client === null || ! $client->isActive() || ! in_array('webhooks', $client->scopes, true) || ! in_array($type, $endpoint->events, true)) {
                continue;
            }
            if (! $this->listings->scope($client)->withTrashed()->whereKey($listing->id)->exists()) {
                continue;
            }
            $delivery = WebhookDelivery::query()->firstOrCreate(
                ['webhook_endpoint_id' => $endpoint->id, 'event_id' => $event->uuid],
                [
                    'event_type' => $type,
                    'payload' => [
                        'id' => $event->uuid,
                        'type' => $type,
                        'created_at' => $event->occurred_at->toIso8601String(),
                        'data' => ['listing' => $this->listings->present($listing, $client->scopes)],
                    ],
                    'next_attempt_at' => now(),
                ],
            );
            if ($delivery->wasRecentlyCreated && $endpoint->status === 'active') {
                DeliverWebhook::dispatch($delivery->id);
            }
        }
    }

    /** The Soldly-Signature header value: HMAC-SHA256 over "timestamp.body". */
    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
