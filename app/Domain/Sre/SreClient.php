<?php

namespace App\Domain\Sre;

use App\Domain\Syndication\Connectors\ClientCredentials;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use Illuminate\Support\Facades\Http;

/**
 * Calls to socialrealestate.ai's partner API (built by MCS's SRE team to the contract in
 * docs/integrations/socialrealestate-ai.md).
 */
class SreClient
{
    public function __construct(private readonly ClientCredentials $credentials) {}

    public function configured(): bool
    {
        return (string) config('sre.client_secret') !== '';
    }

    public function authorizeUrl(string $redirectUri, string $state, string $verifier): string
    {
        return config('sre.base_url').'/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('sre.client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => 'account.link',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * The SRE account behind an authorisation code (used once, when linking).
     *
     * @return array{account_id: string, type: string, name: string|null}
     *
     * @throws PortalUnavailable
     */
    public function linkedAccount(string $code, string $verifier, string $redirectUri): array
    {
        $token = Http::asForm()->timeout(20)->withBasicAuth((string) config('sre.client_id'), (string) config('sre.client_secret'))
            ->post(config('sre.base_url').'/oauth/token', [
                'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $redirectUri,
            ]);
        if (! $token->successful() || ! is_string($token->json('access_token'))) {
            throw new PortalUnavailable('socialrealestate.ai did not accept the sign-in. Please try again.');
        }
        $me = Http::timeout(20)->withToken((string) $token->json('access_token'))->acceptJson()->get(config('sre.base_url').'/api/partner/v1/me');
        if (! $me->successful() || ! is_string($me->json('account_id'))) {
            throw new PortalUnavailable('Could not read your socialrealestate.ai account.');
        }

        return ['account_id' => (string) $me->json('account_id'), 'type' => (string) $me->json('type', 'agency'), 'name' => is_string($me->json('name')) ? $me->json('name') : null];
    }

    /**
     * The account's plan and quota.
     *
     * @return array<string, mixed>|null null when SRE no longer knows the account
     *
     * @throws PortalUnavailable
     */
    public function account(string $accountId): ?array
    {
        $token = $this->credentials->token(config('sre.base_url').'/oauth/token', (string) config('sre.client_id'), (string) config('sre.client_secret'));
        $response = Http::timeout(20)->withToken($token)->acceptJson()->get(config('sre.base_url').'/api/partner/v1/accounts/'.rawurlencode($accountId));
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new PortalUnavailable('socialrealestate.ai is not answering ('.$response->status().').');
        }

        /** @var array<string, mixed> */
        return (array) $response->json();
    }

    /** Sign-up for a paid plan, pre-filled, returning to SoldSolo afterwards. */
    public function joinUrl(string $email, string $name, string $returnTo, ?string $plan = null): string
    {
        return config('sre.base_url').'/join?'.http_build_query(array_filter([
            'plan' => $plan, 'partner' => 'soldly', 'email' => $email, 'name' => $name, 'return_to' => $returnTo,
        ]));
    }
}
