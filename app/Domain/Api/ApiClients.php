<?php

namespace App\Domain\Api;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Cells\Cell;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Partners an agency approves: create (the secret is shown once), change the secret, switch
 * off and on, remove. Tokens are short-lived (one hour) and issued with client credentials.
 */
class ApiClients
{
    public const SCOPES = [
        'listings:read' => 'Read listings as buyers see them',
        'listings:changes' => 'Read the change feed',
        'listings:sold' => 'See sold prices the seller agreed to show',
        'listings:status' => 'Report the listing’s status on the partner’s own site',
        'webhooks' => 'Receive webhooks',
    ];

    public const TOKEN_MINUTES = 60;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $scopes
     * @return array{client: ApiClient, secret: string}
     */
    public function create(?Agency $agency, string $name, array $scopes, ?User $by, ?int $portalId = null): array
    {
        // HQ's own portal clients (no agency) may also hold the internal scopes (Sprint 43.2).
        $scopes = [...ApiScopes::valid($scopes), ...($agency === null && $portalId !== null ? array_values(array_intersect(ApiScopes::INTERNAL, $scopes)) : [])];
        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => 'Choose at least one thing the partner can do.']);
        }
        $secret = 'sk_'.Cell::prefix().Str::random(48);
        $client = ApiClient::query()->create([
            'agency_id' => $agency?->id,
            'portal_id' => $portalId,
            'name' => $name,
            'client_id' => 'cl_'.Cell::prefix().Str::lower(Str::random(24)),
            'secret_hash' => Hash::make($secret),
            'scopes' => $scopes,
            'created_by' => $by?->id,
            'api_version' => 'v2', // clients made from Sprint 13.2 get v2 webhook payloads
        ]);
        $this->audit->log('api_client.created', $client, [], ['name' => $name, 'scopes' => $scopes], $by);

        return ['client' => $client, 'secret' => $secret];
    }

    /** A new secret; the old one stops working and existing tokens are revoked. */
    public function rotate(ApiClient $client, User $by): string
    {
        $secret = 'sk_'.Cell::prefix().Str::random(48);
        $client->forceFill(['secret_hash' => Hash::make($secret)])->save();
        DB::table('api_tokens')->where('api_client_id', $client->id)->delete();
        $this->audit->log('api_client.secret_changed', $client, [], [], $by);

        return $secret;
    }

    public function setStatus(ApiClient $client, bool $active, User $by): void
    {
        $client->forceFill(['status' => $active ? 'active' : 'disabled'])->save();
        if (! $active) {
            DB::table('api_tokens')->where('api_client_id', $client->id)->delete();
            DB::table('webhook_endpoints')->where('api_client_id', $client->id)->where('status', 'active')->update(['status' => 'off', 'updated_at' => now()]);
        }
        $this->audit->log($active ? 'api_client.enabled' : 'api_client.disabled', $client, [], [], $by);
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string}|null
     */
    public function issueToken(string $clientId, string $secret, ?string $requested): ?array
    {
        $client = ApiClient::query()->where('client_id', $clientId)->first();
        if ($client === null || ! $client->isActive() || ! Hash::check($secret, $client->secret_hash)) {
            return null;
        }
        $scopes = $requested === null || trim($requested) === '' ? $client->scopes : array_values(array_intersect($client->scopes, preg_split('/\s+/', trim($requested)) ?: []));
        $token = Cell::prefix('.').Str::random(64);
        DB::table('api_tokens')->insert([
            'api_client_id' => $client->id,
            'token_hash' => hash('sha256', $token),
            'scopes' => json_encode($scopes),
            'expires_at' => now()->addMinutes(self::TOKEN_MINUTES),
            'created_at' => now(),
        ]);
        DB::table('api_tokens')->where('api_client_id', $client->id)->where('expires_at', '<', now())->delete();

        return ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => self::TOKEN_MINUTES * 60, 'scope' => implode(' ', $scopes)];
    }
}
