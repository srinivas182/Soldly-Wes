<?php

namespace App\Domain\Sre;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\DeliverWebhook;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Connect Soldly" from socialrealestate.ai (Sprint 63.1).
 *
 * SRE is a trusted partner app. An agency (principal or admin) or an agent approves it on Soldly, from
 * either back office, and SRE then reads every listing of that connection, gets webhooks straight away
 * and checks every 15 minutes. Soldly checks nothing about SRE plans or packages for a connection.
 */
class SreConnect
{
    public const SETTING = 'sre.connect_app_id';

    /** What SRE asks for. listings:status lets it report draft, live, refused and removed. */
    public const SCOPES = ['listings:read', 'changes', 'agency:read', 'listings:status', 'enquiries:write', 'webhooks'];

    /** Listing events SRE gets by webhook (the connection events are sent on their own). */
    public const EVENTS = ['listing.published', 'listing.updated', 'listing.price_changed', 'listing.under_offer', 'listing.sold', 'listing.withdrawn'];

    /** Events Soldly sends about the connection itself. */
    public const CONNECTION_EVENTS = ['connection.revoked', 'connection.resync_requested'];

    /** One full read (every listing from the start) per connection in this many minutes. */
    public const FULL_SYNC_MINUTES = 5;

    public function __construct(
        private readonly Settings $settings,
        private readonly DeveloperApps $apps,
        private readonly AuditLogger $audit,
    ) {}

    public function app(): ?DeveloperApp
    {
        $id = $this->settings->get(self::SETTING);

        return is_numeric($id) ? DeveloperApp::query()->find((int) $id) : null;
    }

    public function isSre(ApiClient $client): bool
    {
        $id = $this->settings->get(self::SETTING);

        return $client->developer_app_id !== null && is_numeric($id) && $client->developer_app_id === (int) $id;
    }

    /** The SRE portal row, so SRE's status reports land on the listing's Portals panel. */
    public static function portalId(): ?int
    {
        $id = Portal::query()->where('connector', 'sre')->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The active SRE connections for an agency: its own and its agents'.
     *
     * @return Collection<int, ApiClient>
     */
    public function connections(int $agencyId): Collection
    {
        $app = $this->app();
        if ($app === null) {
            return new Collection;
        }

        return ApiClient::query()->with(['user:id,name', 'agency:id,name'])->where('developer_app_id', $app->id)->where('agency_id', $agencyId)
            ->where('status', 'active')->orderByRaw('user_id is not null')->orderBy('id')->get();
    }

    /** The connection that covers this agency as a whole, or this agent. */
    public function connection(int $agencyId, ?int $userId = null): ?ApiClient
    {
        return $this->connections($agencyId)->first(fn (ApiClient $c) => $c->user_id === $userId);
    }

    /** Whether a listing reaches SRE through a connection made from SRE (so Soldly's own push stops). */
    public function covers(Listing $listing): bool
    {
        if ($listing->agency_id === null) {
            return false;
        }

        return $this->connections($listing->agency_id)->contains(fn (ApiClient $c) => $c->user_id === null || $c->user_id === $listing->lead_agent_id);
    }

    /** How many listings a connection shares with SRE now. */
    public function sharedCount(ApiClient $client): int
    {
        return Listing::acrossAgencies()->where('agency_id', $client->agency_id)
            ->when($client->user_id !== null, fn ($q) => $q->where('lead_agent_id', $client->user_id))
            ->whereNotNull('listed_at')->whereIn('status', self::statuses())->count();
    }

    /**
     * SRE's latest status for the connection's listings, counted: draft, live, refused, removed.
     *
     * @return array<string, int>
     */
    public function statusCounts(ApiClient $client): array
    {
        $portal = self::portalId();
        if ($portal === null) {
            return [];
        }
        $listingIds = Listing::acrossAgencies()->where('agency_id', $client->agency_id)
            ->when($client->user_id !== null, fn ($q) => $q->where('lead_agent_id', $client->user_id))->pluck('id');

        /** @var array<string, int> $counts */
        $counts = DB::table('listing_portal_states')->where('portal_id', $portal)->whereIn('listing_id', $listingIds)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all();

        return $counts;
    }

    /**
     * Listing statuses a connection reads with status=all: everything that has been public.
     *
     * @return list<string>
     */
    public static function statuses(): array
    {
        return ['active', 'under_offer', 'sold', 'leased', 'off_market', 'withdrawn'];
    }

    /** "Send everything again": SRE is told to read every listing now, without waiting 15 minutes. */
    public function requestResync(ApiClient $client, User $by): void
    {
        $client->forceFill(['resync_requested_at' => now()])->saveQuietly();
        $this->send($client, 'connection.resync_requested', ['reason' => 'The agency asked to send everything again.']);
        $this->audit->log('sre.connection_resync', $client, [], [], $by);
    }

    /** Disconnect on Soldly: SRE is told, then the connection's tokens end. */
    public function disconnect(ApiClient $client, ?User $by, ?string $reason = null): void
    {
        $reason ??= 'Disconnected on '.Brand::name().'.';
        $this->send($client, 'connection.revoked', ['reason' => $reason]);
        // Access tokens are kept (they no longer work) so SRE is told connection_revoked, not invalid_token;
        // refresh tokens end, and webhooks stop.
        $client->forceFill(['status' => 'disabled'])->save();
        DB::table('api_refresh_tokens')->where('api_client_id', $client->id)->delete();
        DB::table('webhook_endpoints')->where('api_client_id', $client->id)->where('status', 'active')->update(['status' => 'off', 'updated_at' => now()]);
        $this->audit->log('sre.connection_revoked', $client, [], ['reason' => $reason], $by);
    }

    /**
     * Sets up SRE as a trusted partner app, or updates its addresses. Secrets are only made (and
     * returned) the first time.
     *
     * @param  list<string>  $redirectUris
     * @return array{app: DeveloperApp, secrets: array<string, string>|null}
     */
    public function install(User $owner, array $redirectUris, ?string $webhookUrl): array
    {
        $secrets = null;
        $app = $this->app();
        if ($app === null) {
            $developer = $this->apps->register($owner, ['business_name' => 'Social Real Estate', 'country' => 'AU', 'website' => 'https://socialrealestate.ai'])->refresh();
            $created = $this->apps->create($developer, [
                'name' => 'socialrealestate.ai',
                'description' => 'Shows your listings on socialrealestate.ai. They arrive there as drafts; you choose how to list them on socialrealestate.ai.',
                'website' => 'https://socialrealestate.ai',
                'scopes' => self::SCOPES,
                'redirect_uris' => $redirectUris,
            ], $owner);
            $app = $created['app'];
            $secrets = $created['secrets'];
            $this->settings->set(self::SETTING, $app->id);
        } else {
            $this->apps->update($app, ['name' => $app->name, 'description' => $app->description, 'website' => $app->website, 'scopes' => self::SCOPES, 'redirect_uris' => $redirectUris], $owner);
        }
        // Trusted: built by MCS for the same owner, so it needs no outside review.
        $app->forceFill(['review_status' => 'approved', 'reviewed_at' => now(), 'review_note' => 'First-party partner (Sprint 63.1).'])->save();
        $this->apps->setWebhook($app, $webhookUrl, $webhookUrl !== null && $webhookUrl !== '' ? self::EVENTS : [], $owner);
        if ($secrets !== null) {
            $secrets['webhook'] = $app->webhook_secret;
        }

        return ['app' => $app, 'secrets' => $secrets];
    }

    /**
     * A connection event, straight to SRE's webhook address for that connection.
     *
     * @param  array<string, mixed>  $data
     */
    private function send(ApiClient $client, string $type, array $data): void
    {
        $endpoint = WebhookEndpoint::query()->where('api_client_id', $client->id)->first();
        if ($endpoint === null) {
            return;
        }
        $id = (string) Str::uuid();
        $delivery = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpoint->id,
            'event_id' => $id,
            'event_type' => $type,
            'payload' => ['id' => $id, 'type' => $type, 'connection_id' => $client->client_id, 'api_version' => 'v2', 'created_at' => now()->toIso8601String(), 'data' => [
                'connection_id' => $client->client_id,
                'type' => $client->user_id === null ? 'agency' : 'agent',
                'agency_id' => $client->agency?->slug,
                ...$data,
            ]],
            'next_attempt_at' => now(),
        ]);
        DeliverWebhook::dispatch($delivery->id);
    }

    /** Only connections to this agency, never another's (used by the agency's own pages). */
    public function ownedBy(Agency $agency, int $clientId): ?ApiClient
    {
        return $this->connections($agency->id)->first(fn (ApiClient $c) => $c->id === $clientId);
    }
}
