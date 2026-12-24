<?php

namespace App\Domain\Developer;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiClients;
use App\Domain\Api\ApiScopes;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Developer\Models\AppClient;
use App\Domain\Developer\Models\DeveloperApp;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * OAuth 2.0 for developer apps (Sprint 13.1):
 * - authorisation code with PKCE (S256): an agency principal approves the app and the app gets
 *   a token for that agency only, plus a refresh token that changes on every use;
 * - client credentials with a sandbox client: a token for the app's own sandbox agency.
 * v1 clients made by agencies keep using client credentials (ApiClients::issueToken).
 */
class OAuthServer
{
    public const CODE_MINUTES = 10;

    public const REFRESH_DAYS = 30;

    /** A used refresh token gives the same answer again for this long (a lost answer doesn't end the connection). */
    public const REPLAY_SECONDS = 60;

    public function __construct(private readonly DeveloperApps $apps, private readonly Sandbox $sandbox) {}

    public function appClient(string $clientId): ?AppClient
    {
        return AppClient::query()->with('app.developer')->where('client_id', $clientId)->first();
    }

    /**
     * Checks an authorisation request before showing the approval screen.
     *
     * @param  array<string, mixed>  $query
     * @return array{client: AppClient, app: DeveloperApp, redirect_uri: string, scopes: list<string>, state: string|null, challenge: string}|string the request, or what's wrong in plain words
     */
    public function check(array $query): array|string
    {
        $client = is_string($query['client_id'] ?? null) ? $this->appClient($query['client_id']) : null;
        $app = $client?->app;
        if ($client === null || $app === null) {
            return 'This app isn’t registered with '.Brand::name().'.';
        }
        $redirect = (string) ($query['redirect_uri'] ?? '');
        if (! in_array($redirect, $app->redirect_uris, true)) {
            return 'The app sent you to an address it hasn’t registered, so '.Brand::name().' stopped here to keep your agency safe.';
        }
        if (($query['response_type'] ?? null) !== 'code') {
            return 'The app asked in a way '.Brand::name().' doesn’t support (response_type must be code).';
        }
        if (($query['code_challenge_method'] ?? null) !== 'S256' || ! is_string($query['code_challenge'] ?? null) || ! preg_match('/^[A-Za-z0-9_-]{43,128}$/', $query['code_challenge'])) {
            return 'The app must use PKCE (code_challenge with code_challenge_method S256).';
        }
        if ($app->suspended_at !== null) {
            return Brand::name().' has suspended this app.';
        }
        if (! $client->isSandbox() && ! $app->canConnect()) {
            return 'This app is waiting for '.Brand::name().'’s review before agencies can connect it.';
        }
        $asked = is_string($query['scope'] ?? null) && trim($query['scope']) !== '' ? (preg_split('/\s+/', trim($query['scope'])) ?: []) : $app->scopes;
        $scopes = array_values(array_intersect($app->scopes, ApiScopes::valid(array_map('strval', $asked))));
        if ($scopes === []) {
            return 'The app didn’t ask for anything it is registered for.';
        }

        return ['client' => $client, 'app' => $app, 'redirect_uri' => $redirect, 'scopes' => $scopes, 'state' => is_string($query['state'] ?? null) ? $query['state'] : null, 'challenge' => (string) $query['code_challenge']];
    }

    /**
     * Approved: a one-time code for the app to swap for tokens. In the sandbox the developer
     * approves for their own sandbox agency.
     *
     * @param  array{client: AppClient, app: DeveloperApp, redirect_uri: string, scopes: list<string>, state: string|null, challenge: string}  $request
     * @param  list<string>  $scopes
     */
    public function approve(array $request, ?Agency $agency, array $scopes, User $by, ?User $agent = null): string
    {
        $scopes = array_values(array_intersect($request['scopes'], $scopes));
        $grant = $request['client']->isSandbox() ? $this->sandbox->ensure($request['app']) : $this->apps->grant($agency ?? throw new \InvalidArgumentException('An agency is needed.'), $request['app'], $scopes, $by, $agent);
        $code = Str::random(48);
        DB::table('oauth_codes')->insert([
            'developer_app_id' => $request['app']->id, 'api_client_id' => $grant->id, 'environment' => $request['client']->environment,
            'code_hash' => hash('sha256', $code), 'redirect_uri' => $request['redirect_uri'], 'code_challenge' => $request['challenge'],
            'scopes' => json_encode($scopes), 'expires_at' => now()->addMinutes(self::CODE_MINUTES), 'created_at' => now(),
        ]);

        return $code;
    }

    /**
     * The token endpoint for developer apps.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: int, body: array<string, mixed>}
     */
    public function token(string $clientId, string $secret, array $input): array
    {
        $client = $this->appClient($clientId);
        $app = $client?->app;
        if ($client === null || $app === null || ! $client->checkSecret($secret)) {
            return ['status' => 401, 'body' => ['error' => 'invalid_client']];
        }
        if ($app->suspended_at !== null || $app->developer?->status !== 'active') {
            return ['status' => 401, 'body' => ['error' => 'invalid_client', 'error_description' => 'This app is suspended.']];
        }
        $client->forceFill(['last_used_at' => now()])->saveQuietly();

        return match ($input['grant_type'] ?? null) {
            'client_credentials' => $client->isSandbox()
                ? $this->sandboxToken($app, $input['scope'] ?? null)
                : ['status' => 400, 'body' => ['error' => 'unauthorized_client', 'error_description' => 'Live apps get a token for each agency through the authorisation code flow. Use your sandbox client for client credentials.']],
            'authorization_code' => $this->exchange($client, $input),
            'refresh_token' => $this->refresh($client, $input),
            default => ['status' => 400, 'body' => ['error' => 'unsupported_grant_type']],
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{status: int, body: array<string, mixed>}
     */
    private function exchange(AppClient $client, array $input): array
    {
        $row = DB::table('oauth_codes')->where('code_hash', hash('sha256', (string) ($input['code'] ?? '')))->where('developer_app_id', $client->developer_app_id)
            ->where('environment', $client->environment)->first();
        $verifier = (string) ($input['code_verifier'] ?? '');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if ($row === null || $row->used_at !== null || now()->gt($row->expires_at) || $row->redirect_uri !== ($input['redirect_uri'] ?? null) || ! hash_equals((string) $row->code_challenge, $challenge)) {
            if ($row !== null && $row->used_at !== null) {
                // A code used twice: someone may have copied it, so its tokens end now (RFC 6749 4.1.2).
                DB::table('api_tokens')->where('api_client_id', $row->api_client_id)->delete();
                DB::table('api_refresh_tokens')->where('api_client_id', $row->api_client_id)->delete();
            }

            return ['status' => 400, 'body' => ['error' => 'invalid_grant']];
        }
        DB::table('oauth_codes')->where('id', $row->id)->update(['used_at' => now()]);
        $grant = ApiClient::query()->whereKey((int) $row->api_client_id)->first();
        if ($grant === null || ! $grant->isActive()) {
            return ['status' => 400, 'body' => ['error' => 'invalid_grant']];
        }
        /** @var list<string> $scopes */
        $scopes = json_decode((string) $row->scopes, true) ?: [];

        return ['status' => 200, 'body' => $this->issue($grant, array_values(array_intersect($grant->scopes, $scopes)), true)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{status: int, body: array<string, mixed>}
     */
    private function refresh(AppClient $client, array $input): array
    {
        $row = DB::table('api_refresh_tokens')->where('token_hash', hash('sha256', (string) ($input['refresh_token'] ?? '')))->first();
        $grant = $row !== null ? ApiClient::query()->whereKey((int) $row->api_client_id)->first() : null;
        if ($row === null || $grant === null || $grant->developer_app_id !== $client->developer_app_id || now()->gt($row->expires_at) || ! $grant->isActive()) {
            return ['status' => 400, 'body' => ['error' => 'invalid_grant']];
        }
        if ($row->used_at !== null) {
            // Sprint 63.1: a partner whose answer got lost may ask again within a minute and gets the same answer.
            if ($row->replay_body !== null && now()->subSeconds(self::REPLAY_SECONDS)->lte($row->used_at)) {
                /** @var array<string, mixed> $body */
                $body = json_decode(Crypt::decryptString((string) $row->replay_body), true) ?: [];

                return ['status' => 200, 'body' => $body];
            }
            // Refresh tokens are used once. Seeing one again later means it leaked: end them all.
            DB::table('api_refresh_tokens')->where('api_client_id', $grant->id)->delete();
            DB::table('api_tokens')->where('api_client_id', $grant->id)->delete();

            return ['status' => 400, 'body' => ['error' => 'invalid_grant']];
        }
        /** @var list<string> $scopes */
        $scopes = json_decode((string) $row->scopes, true) ?: [];
        $body = $this->issue($grant, array_values(array_intersect($grant->scopes, $scopes)), true);
        DB::table('api_refresh_tokens')->where('id', $row->id)->update(['used_at' => now(), 'replay_body' => Crypt::encryptString((string) json_encode($body))]);

        return ['status' => 200, 'body' => $body];
    }

    /**
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    private function issue(ApiClient $grant, array $scopes, bool $withRefresh): array
    {
        $token = Str::random(64);
        DB::table('api_tokens')->insert(['api_client_id' => $grant->id, 'token_hash' => hash('sha256', $token), 'scopes' => json_encode($scopes), 'expires_at' => now()->addMinutes(ApiClients::TOKEN_MINUTES), 'created_at' => now()]);
        DB::table('api_tokens')->where('api_client_id', $grant->id)->where('expires_at', '<', now())->delete();
        $body = ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => ApiClients::TOKEN_MINUTES * 60, 'scope' => implode(' ', $scopes), 'agency_id' => $grant->agency?->slug];
        // Sprint 63.1: who the connection is for, so the partner can show "Connected" with the right name.
        $agency = $grant->agency;
        $body['connection'] = [
            'id' => $grant->client_id,
            'type' => $grant->user_id === null ? 'agency' : 'agent',
            'agency' => $agency === null ? null : ['id' => $agency->slug, 'name' => $agency->name, 'abn' => $agency->abn, 'licence' => $agency->licence_number, 'licence_state' => $agency->licence_state],
            'agent' => $grant->user === null ? null : ['name' => $grant->user->name, 'email' => $grant->user->email],
        ];
        // The same at the top level, as socialrealestate.ai reads it (24 Dec 2026).
        $body['connection_id'] = $grant->client_id;
        $body['type'] = $body['connection']['type'];
        $body['agency_name'] = $agency?->name;
        if ($withRefresh) {
            $refresh = Str::random(64);
            DB::table('api_refresh_tokens')->insert(['api_client_id' => $grant->id, 'token_hash' => hash('sha256', $refresh), 'scopes' => json_encode($scopes), 'expires_at' => now()->addDays(self::REFRESH_DAYS), 'created_at' => now()]);
            $body['refresh_token'] = $refresh;
        }

        return $body;
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function sandboxToken(DeveloperApp $app, mixed $scope): array
    {
        $grant = $this->sandbox->ensure($app);

        return ['status' => 200, 'body' => $this->issue($grant, $this->requested($grant->scopes, $scope), false)];
    }

    /**
     * @param  list<string>  $granted
     * @return list<string>
     */
    private function requested(array $granted, mixed $scope): array
    {
        return is_string($scope) && trim($scope) !== '' ? array_values(array_intersect($granted, preg_split('/\s+/', trim($scope)) ?: [])) : $granted;
    }
}
