<?php

namespace App\Domain\Developer;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiScopes;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\V2Events;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Developer\Models\AppClient;
use App\Domain\Developer\Models\Developer;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\SreConnect;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Developer accounts and their apps (Sprint 13.1): sign-up, apps and credentials, SoldSolo's
 * review of apps that reach personal information, suspension, and the agency's approval, which
 * gives the app an API client for that agency only.
 */
class DeveloperApps
{
    public const TERMS_VERSION = '2027-01';

    public function __construct(private readonly AuditLogger $audit, private readonly SafeUrl $safeUrl) {}

    /**
     * @param  array{business_name: string, abn?: string|null, country: string, website?: string|null, privacy_email?: string|null}  $data
     */
    public function register(User $user, array $data): Developer
    {
        $developer = Developer::query()->updateOrCreate(['user_id' => $user->id], [
            'business_name' => trim($data['business_name']),
            'abn' => ($abn = preg_replace('/\D/', '', (string) ($data['abn'] ?? ''))) !== '' ? $abn : null,
            'country' => strtoupper($data['country']),
            'website' => $data['website'] ?? null,
            'privacy_email' => $data['privacy_email'] ?? null,
            'terms_version' => self::TERMS_VERSION,
            'terms_accepted_at' => now(),
        ]);
        $this->audit->log('developer.registered', $developer, [], ['country' => $developer->country], $user);

        return $developer;
    }

    /**
     * @param  array{name: string, description: string, website?: string|null, scopes: list<string>, redirect_uris: list<string>}  $data
     * @return array{app: DeveloperApp, secrets: array<string, string>}
     */
    public function create(Developer $developer, array $data, User $by): array
    {
        if ($developer->status !== 'active') {
            throw ValidationException::withMessages(['name' => 'Your developer account is suspended.']);
        }
        $app = DB::transaction(function () use ($developer, $data): DeveloperApp {
            return DeveloperApp::query()->create([
                'developer_id' => $developer->id,
                ...$this->clean($data),
                'webhook_secret' => 'whsec_'.Str::random(40),
                'inbox_token' => Str::lower(Str::random(32)),
            ]);
        });
        $secrets = [];
        foreach (['sandbox', 'live'] as $env) {
            $secret = $this->secret($env);
            AppClient::query()->create(['developer_app_id' => $app->id, 'environment' => $env, 'client_id' => ($env === 'sandbox' ? 'sbx_' : 'app_').Str::lower(Str::random(24)), 'secret_hash' => Hash::make($secret)]);
            $secrets[$env] = $secret;
        }
        if ($app->needsReview()) {
            $app->forceFill(['review_status' => 'pending'])->save();
        }
        $this->audit->log('developer_app.created', $app, [], ['scopes' => $app->scopes], $by);

        return ['app' => $app, 'secrets' => $secrets];
    }

    /**
     * @param  array{name: string, description: string, website?: string|null, scopes: list<string>, redirect_uris: list<string>}  $data
     */
    public function update(DeveloperApp $app, array $data, User $by): void
    {
        $before = $app->scopes;
        $app->fill($this->clean($data));
        // Asking for more personal information than was reviewed goes back to review.
        if ($app->needsReview() && ($app->review_status !== 'approved' || array_diff(array_intersect($app->scopes, ApiScopes::PERSONAL), $before) !== [])) {
            $app->review_status = 'pending';
        }
        $app->save();
        // Agencies keep only what they approved, and lose what the app no longer asks for.
        ApiClient::query()->where('developer_app_id', $app->id)->get()->each(function (ApiClient $client) use ($app): void {
            $client->forceFill(['name' => $app->name, 'scopes' => array_values(array_intersect($client->scopes, $app->scopes))])->save();
        });
        $this->audit->log('developer_app.updated', $app, [], ['scopes' => $app->scopes], $by);
    }

    /** A new secret; the old one keeps working for 24 hours so the partner can deploy. */
    public function rollSecret(AppClient $client, User $by): string
    {
        $secret = $this->secret($client->environment);
        $client->forceFill(['previous_secret_hash' => $client->secret_hash, 'previous_expires_at' => now()->addDay(), 'secret_hash' => Hash::make($secret)])->save();
        $this->audit->log('app_client.secret_rolled', $client, [], ['environment' => $client->environment], $by);

        return $secret;
    }

    /**
     * Where webhooks go, for every agency that approved the app (and its sandbox).
     *
     * @param  list<string>  $events
     */
    public function setWebhook(DeveloperApp $app, ?string $url, array $events, User $by): void
    {
        if ($url !== null && $url !== '' && WebhookTester::inboxFor($url) === null && ($problem = $this->safeUrl->problem($url)) !== null) {
            throw ValidationException::withMessages(['webhook_url' => $problem]);
        }
        $events = array_values(array_intersect(self::webhookEvents(), $events));
        if ($url !== null && $url !== '' && $events === []) {
            throw ValidationException::withMessages(['webhook_events' => 'Choose at least one event.']);
        }
        $app->forceFill(['webhook_url' => $url !== '' ? $url : null, 'webhook_events' => $events])->save();
        $this->syncWebhooks($app);
        $this->audit->log('developer_app.webhook', $app, [], ['url' => $url, 'events' => $events], $by);
    }

    public function rollWebhookSecret(DeveloperApp $app, User $by): string
    {
        $secret = 'whsec_'.Str::random(40);
        $app->forceFill(['webhook_secret' => $secret])->save();
        $this->syncWebhooks($app);
        $this->audit->log('developer_app.webhook_secret_rolled', $app, [], [], $by);

        return $secret;
    }

    /** Keep one endpoint per approved agency in step with the app's webhook settings. */
    public function syncWebhooks(DeveloperApp $app): void
    {
        $clients = ApiClient::query()->where('developer_app_id', $app->id)->get();
        foreach ($clients as $client) {
            $endpoint = WebhookEndpoint::query()->where('api_client_id', $client->id)->first();
            $wanted = $app->webhook_url !== null && $client->isActive() && $app->suspended_at === null && in_array('webhooks', $client->scopes, true);
            if (! $wanted) {
                $endpoint?->forceFill(['status' => 'off'])->save();

                continue;
            }
            $fields = ['url' => $app->webhook_url, 'secret' => $app->webhook_secret, 'events' => $app->webhook_events ?? []];
            if ($endpoint === null) {
                WebhookEndpoint::query()->create(['api_client_id' => $client->id, ...$fields]);
            } else {
                $endpoint->forceFill([...$fields, 'status' => $endpoint->status === 'off' ? 'active' : $endpoint->status])->save();
            }
        }
    }

    /**
     * An agency approves the app ("Connect to SoldSolo"): an API client for that agency with the
     * scopes it agreed to. Approving again changes the scopes and switches it back on.
     *
     * An agent can approve an app that allows agent connections (socialrealestate.ai, Sprint 63.1): the
     * connection then covers only the listings that agent leads.
     *
     * @param  list<string>  $scopes
     */
    public function grant(Agency $agency, DeveloperApp $app, array $scopes, User $by, ?User $agent = null): ApiClient
    {
        if (! $app->canConnect()) {
            throw ValidationException::withMessages(['app' => 'This app can’t be connected right now.']);
        }
        $scopes = array_values(array_intersect($app->scopes, ApiScopes::valid($scopes)));
        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => 'Allow at least one thing.']);
        }
        /** @var ApiClient $client */
        $client = ApiClient::query()->firstOrNew(['agency_id' => $agency->id, 'developer_app_id' => $app->id, 'user_id' => $agent?->id]);
        if (! $client->exists) {
            $client->fill(['client_id' => 'grt_'.Str::lower(Str::random(24)), 'secret_hash' => Hash::make(Str::random(40)), 'created_by' => $by->id]);
        }
        $client->fill(['name' => $app->name, 'scopes' => $scopes, 'status' => 'active', 'api_version' => 'v2']);
        if (self::isSre($app)) {
            // socialrealestate.ai is also a listing destination: its status reports go on the Portals panel.
            $client->forceFill(['portal_id' => SreConnect::portalId()]);
        }
        $client->forceFill(['granted_by' => $by->id, 'granted_at' => now()])->save();
        $this->syncWebhooks($app);
        $this->audit->log('developer_app.granted', $client, [], ['app' => $app->id, 'scopes' => $scopes, 'agent' => $agent?->id], $by);

        return $client;
    }

    /** Whether this is socialrealestate.ai's "Connect Soldly" app (Sprint 63.1). */
    public static function isSre(DeveloperApp $app): bool
    {
        $id = app(Settings::class)->get(SreConnect::SETTING);

        return is_numeric($id) && $app->id === (int) $id;
    }

    /** SoldSolo's review of apps that reach personal information. */
    public function review(DeveloperApp $app, bool $approve, ?string $note, User $by): void
    {
        $app->forceFill(['review_status' => $approve ? 'approved' : 'declined', 'review_note' => $note, 'reviewed_at' => now()])->save();
        $this->audit->log($approve ? 'developer_app.approved' : 'developer_app.declined', $app, [], ['note' => $note], $by);
    }

    /** Suspend an app across every agency at once (abuse, breach of the partner terms). */
    public function suspend(DeveloperApp $app, bool $suspend, ?string $reason, User $by): void
    {
        $app->forceFill(['suspended_at' => $suspend ? now() : null, 'suspended_reason' => $suspend ? $reason : null])->save();
        $clients = ApiClient::query()->where('developer_app_id', $app->id)->pluck('id');
        if ($suspend) {
            DB::table('api_tokens')->whereIn('api_client_id', $clients)->delete();
            DB::table('api_refresh_tokens')->whereIn('api_client_id', $clients)->delete();
        }
        $this->syncWebhooks($app);
        $this->audit->log($suspend ? 'developer_app.suspended' : 'developer_app.unsuspended', $app, [], ['reason' => $reason], $by);
    }

    /**
     * Calls a day for the last 30 days, with errors and the average time taken.
     *
     * @return list<array{day: string, calls: int, errors: int, ms: int}>
     */
    public function usage(DeveloperApp $app): array
    {
        $rows = DB::table('api_request_logs')->whereIn('api_client_id', ApiClient::query()->where('developer_app_id', $app->id)->select('id'))
            ->where('created_at', '>=', now()->subDays(30)->startOfDay())
            ->selectRaw('date(created_at) as day, count(*) as calls, sum(case when status >= 400 then 1 else 0 end) as errors, avg(duration_ms) as ms')
            ->groupByRaw('date(created_at)')->orderBy('day')->get();

        return array_values($rows->map(fn ($r) => ['day' => (string) $r->day, 'calls' => (int) $r->calls, 'errors' => (int) $r->errors, 'ms' => (int) round((float) $r->ms)])->all());
    }

    /**
     * The agencies that approved the app.
     *
     * @return Collection<int, ApiClient>
     */
    public function grants(DeveloperApp $app): Collection
    {
        return ApiClient::query()->with('agency')->where('developer_app_id', $app->id)->whereHas('agency', fn ($q) => $q->where('is_sandbox', false))->latest('granted_at')->get();
    }

    /**
     * @return list<string>
     */
    public static function webhookEvents(): array
    {
        return array_keys(V2Events::TYPES);
    }

    /**
     * @param  array{name: string, description: string, website?: string|null, scopes: list<string>, redirect_uris: list<string>}  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        $scopes = ApiScopes::valid($data['scopes']);
        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => 'Choose at least one thing the app needs.']);
        }
        $uris = [];
        foreach ($data['redirect_uris'] as $i => $uri) {
            $uri = trim($uri);
            if ($uri === '') {
                continue;
            }
            $host = (string) parse_url($uri, PHP_URL_HOST);
            $local = in_array($host, ['localhost', '127.0.0.1'], true);
            if (! filter_var($uri, FILTER_VALIDATE_URL) || (parse_url($uri, PHP_URL_SCHEME) !== 'https' && ! $local) || parse_url($uri, PHP_URL_FRAGMENT) !== null) {
                throw ValidationException::withMessages(["redirect_uris.{$i}" => 'Use a full https address without a # part (http is fine for localhost).']);
            }
            $uris[] = $uri;
        }

        return ['name' => trim($data['name']), 'description' => trim($data['description']), 'website' => $data['website'] ?? null, 'scopes' => $scopes, 'redirect_uris' => array_values(array_unique($uris))];
    }

    private function secret(string $env): string
    {
        return ($env === 'sandbox' ? 'sk_test_' : 'sk_live_').Str::random(48);
    }
}
