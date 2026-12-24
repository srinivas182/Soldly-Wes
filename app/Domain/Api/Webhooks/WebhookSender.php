<?php

namespace App\Domain\Api\Webhooks;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Webhooks\Notifications\WebhookEndpointPaused;
use App\Domain\Developer\WebhookTester;
use App\Domain\Shared\Http\SafeUrl;
use App\Http\Middleware\AuthenticateApiClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Sends one delivery, signed. Failures retry with growing gaps for 24 hours; an endpoint that
 * has failed for 3 days is paused and the agency is told. Calls to one partner stay within its
 * rate (120 a minute, shared with its API calls' limit figure).
 */
class WebhookSender
{
    /** Minutes before each retry; the last value repeats until 24 hours have passed. */
    public const BACKOFF = [1, 5, 15, 60, 180, 360];

    public const GIVE_UP_HOURS = 24;

    public const PAUSE_DAYS = 3;

    public function __construct(private readonly SafeUrl $safeUrl) {}

    public function send(WebhookDelivery $delivery): void
    {
        $endpoint = $delivery->endpoint;
        if ($endpoint === null || in_array($delivery->status, ['delivered', 'gave_up'], true)) {
            return;
        }
        if ($endpoint->status !== 'active' && ! in_array($delivery->event_type, ['ping', 'connection.revoked'], true)) {
            return; // waits; switching the endpoint back on sends it
        }

        $key = 'webhooks:'.$endpoint->api_client_id;
        if (RateLimiter::tooManyAttempts($key, AuthenticateApiClient::RATE_PER_MINUTE)) {
            $delivery->forceFill(['next_attempt_at' => now()->addSeconds(RateLimiter::availableIn($key))])->save();

            return;
        }
        RateLimiter::hit($key, 60);

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $inbox = WebhookTester::inboxFor($endpoint->url);
        $options = $inbox !== null ? null : $this->safeUrl->options($endpoint->url);
        $status = null;
        $error = null;
        if ($inbox !== null) {
            // A developer's test inbox (Sprint 13.1): saved here, no network call.
            app(WebhookTester::class)->receive($inbox, 'POST', [
                'Content-Type' => 'application/json', 'User-Agent' => 'Soldly-Webhooks/1', 'Soldly-Event-Id' => $delivery->event_id, 'Soldly-Event-Type' => $delivery->event_type,
                'Soldly-Signature' => Webhooks::signature($endpoint->secret, now()->getTimestamp(), $body),
            ], $body);
            $status = 200;
        } elseif ($options === null) {
            $error = (string) $this->safeUrl->problem($endpoint->url);
        } else {
            try {
                $response = Http::withOptions($options)->timeout(10)->connectTimeout(5)
                    ->withHeaders([
                        'Soldly-Signature' => Webhooks::signature($endpoint->secret, now()->getTimestamp(), $body),
                        'Soldly-Event-Id' => $delivery->event_id,
                        'Soldly-Event-Type' => $delivery->event_type,
                        'User-Agent' => 'Soldly-Webhooks/1',
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint->url);
                $status = $response->status();
                $error = $response->successful() ? null : 'The partner answered '.$status.'.';
            } catch (Throwable $e) {
                $error = 'Could not reach the partner: '.mb_substr($e->getMessage(), 0, 200);
            }
        }

        $attempts = $delivery->attempts + 1;
        if ($error === null) {
            $delivery->forceFill(['status' => 'delivered', 'attempts' => $attempts, 'response_status' => $status, 'last_error' => null, 'delivered_at' => now(), 'next_attempt_at' => null])->save();
            $endpoint->forceFill(['failing_since' => null, 'last_success_at' => now()])->save();

            return;
        }

        $giveUp = $delivery->event_type === 'ping' || $delivery->created_at->lte(now()->subHours(self::GIVE_UP_HOURS));
        $wait = self::BACKOFF[min($attempts - 1, count(self::BACKOFF) - 1)];
        $delivery->forceFill([
            'status' => $giveUp ? 'gave_up' : 'failed',
            'attempts' => $attempts,
            'response_status' => $status,
            'last_error' => mb_substr($error, 0, 300),
            'next_attempt_at' => $giveUp ? null : now()->addMinutes($wait),
        ])->save();

        if ($delivery->event_type === 'ping') {
            return;
        }
        $endpoint->failing_since ??= now();
        if ($endpoint->status === 'active' && $endpoint->failing_since->lte(now()->subDays(self::PAUSE_DAYS))) {
            $endpoint->forceFill(['status' => 'paused', 'paused_at' => now()]);
            $agency = $endpoint->client?->agency_id !== null ? Agency::query()->whereKey($endpoint->client->agency_id)->first() : null;
            if ($agency !== null) {
                Notification::send($agency->principals(), new WebhookEndpointPaused((string) $endpoint->client->name, $endpoint->url));
            }
        }
        $endpoint->save();
    }
}
