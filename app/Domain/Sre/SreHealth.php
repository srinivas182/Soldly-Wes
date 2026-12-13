<?php

namespace App\Domain\Sre;

use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Sre\Notifications\SreConnectionFailing;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * How the socialrealestate.ai connection is doing (Sprint 29.8), for the Integrations card's Test
 * button and an hourly alert to super admins: SRE's access to SoldSolo's listings, webhook
 * deliveries to SRE in the past 24 hours, and the last event SRE sent back.
 */
class SreHealth
{
    /** Alert when deliveries to SRE have been failing for this long. */
    public const ALERT_AFTER_MINUTES = 60;

    /**
     * @return array{has_access: bool, endpoint: string|null, sent: int, failed: int, failing_since: Carbon|null, paused: bool, last_event_at: Carbon|null}
     */
    public function snapshot(): array
    {
        $client = SreMemberships::apiClient();
        $endpoint = $client !== null ? WebhookEndpoint::query()->where('api_client_id', $client->id)->first() : null;
        $deliveries = $endpoint !== null ? WebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)->where('created_at', '>=', now()->subDay())->where('event_type', '!=', 'ping') : null;
        $last = DB::table('partner_inbound_events')->where('partner', 'sre')->max('created_at');

        return [
            'has_access' => $client !== null,
            'endpoint' => $endpoint?->url,
            'sent' => $deliveries !== null ? (clone $deliveries)->where('status', 'delivered')->count() : 0,
            'failed' => $deliveries !== null ? (clone $deliveries)->whereIn('status', ['failed', 'retrying'])->count() : 0,
            'failing_since' => $endpoint?->failing_since,
            'paused' => $endpoint !== null && $endpoint->status === 'paused',
            'last_event_at' => is_string($last) ? Carbon::parse($last) : null,
        ];
    }

    /** Hourly: tells super admins once a day while deliveries to SRE keep failing. Returns whether it alerted. */
    public function alertIfFailing(): bool
    {
        $s = $this->snapshot();
        $failing = $s['paused'] || ($s['failing_since'] !== null && $s['failing_since']->lte(now()->subMinutes(self::ALERT_AFTER_MINUTES)));
        if (! $failing || ! Cache::add('sre-health-alerted', true, now()->addDay())) {
            return false;
        }
        $admins = User::query()->get()->filter(fn (User $u) => $u->isSuperAdmin());
        Notification::send($admins, new SreConnectionFailing($s['endpoint'], $s['failing_since'], $s['paused']));

        return true;
    }
}
