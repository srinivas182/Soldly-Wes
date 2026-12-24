<?php

namespace App\Domain\Api\Webhooks;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Api\ApiListings;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\PartnerEvents;
use App\Domain\Api\V2\ApiV2;
use App\Domain\Api\V2\V2Events;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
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
        $events = array_values(array_intersect(self::eventsFor($client), $events));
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
            'payload' => ['id' => $id, 'type' => 'ping', 'created_at' => now()->toIso8601String(), 'data' => ['message' => 'Webhook test from '.Brand::name()]],
            'next_attempt_at' => now(),
        ]);
        app(WebhookSender::class)->send($delivery);

        return $delivery->refresh();
    }

    /**
     * Called by the outbox consumer for listing, enquiry, inspection and agent events. v1
     * clients get v1's listing events and payloads; v2 clients get every event their scopes
     * allow, in v2's shape (Sprint 13.2).
     */
    public function queue(OutboxEvent $event): void
    {
        $payload = $event->payload ?? [];
        $v2 = V2Events::describe($event->aggregate_type, (int) $event->aggregate_id, $event->event_type, $payload);
        $listing = $event->aggregate_type === 'listing' ? ($v2['listing'] ?? Listing::acrossAgencies()->withTrashed()->whereKey($event->aggregate_id)->first()) : null;
        $v1Type = $listing !== null ? PartnerEvents::map($event->event_type, $payload, $listing) : null;
        if ($v2 === null && $v1Type === null) {
            return;
        }

        // Paused endpoints keep collecting events, sent when the agency switches them back on.
        $endpoints = WebhookEndpoint::query()->whereIn('status', ['active', 'paused'])->with('client')->get();
        foreach ($endpoints as $endpoint) {
            $client = $endpoint->client;
            if ($client === null || ! $client->isActive() || ! in_array('webhooks', $client->scopes, true)) {
                continue;
            }
            if ($client->api_version === 'v1') {
                if ($v1Type === null || ! in_array($v1Type, $endpoint->events, true) || ! $this->listings->scope($client)->withTrashed()->whereKey($listing->id)->exists()) {
                    continue;
                }
                $type = $v1Type;
                $data = ['listing' => $this->listings->present($listing, $client->scopes)];
            } else {
                if ($v2 === null || ! V2Events::allowed($v2['type'], $client->scopes) || ! in_array($v2['type'], $endpoint->events, true) || ! $this->sees($client, $v2)) {
                    continue;
                }
                $type = $v2['type'];
                $data = V2Events::data($v2, $client, app(ApiV2::class));
            }
            $delivery = WebhookDelivery::query()->firstOrCreate(
                ['webhook_endpoint_id' => $endpoint->id, 'event_id' => $event->uuid],
                [
                    'event_type' => $type,
                    'payload' => ['id' => $event->uuid, 'type' => $type, 'connection_id' => $client->client_id, 'api_version' => $client->api_version, 'created_at' => $event->occurred_at->toIso8601String(), 'data' => $data],
                    'next_attempt_at' => now(),
                ],
            );
            if ($delivery->wasRecentlyCreated && $endpoint->status === 'active') {
                DeliverWebhook::dispatch($delivery->id);
            }
        }
    }

    /**
     * The event is about this partner's agency (or an agency or seller linked to it).
     *
     * @param  array{type: string, resource: string, id: string, listing: Listing|null, model: mixed}  $event
     */
    private function sees(ApiClient $client, array $event): bool
    {
        if ($event['listing'] !== null) {
            return $this->listings->scope($client)->withTrashed()->whereKey($event['listing']->id)->exists();
        }
        if ($client->user_id !== null) {
            return false; // an agent's own connection gets only its listings' events (Sprint 63.1)
        }
        $agencyId = $event['model'] instanceof AgentProfile ? $event['model']->agency_id : null;

        return $agencyId !== null && ($client->agency_id === $agencyId
            || ($client->agency_id === null && DB::table('api_client_grants')->where('api_client_id', $client->id)->where('agency_id', $agencyId)->exists()));
    }

    /**
     * The events a client can choose from.
     *
     * @return list<string>
     */
    public static function eventsFor(ApiClient $client): array
    {
        return $client->api_version === 'v1' ? self::EVENTS : array_keys(V2Events::TYPES);
    }

    /** The Soldly-Signature header value: HMAC-SHA256 over "timestamp.body". */
    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
