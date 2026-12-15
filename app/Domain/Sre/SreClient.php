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
    public function joinUrl(string $email, string $name, string $returnTo, ?string $plan = null, ?string $referrer = null): string
    {
        // "partner=soldly" credits Soldly with the referral; "referrer" is the agency's own partner code (Sprint 43.3).
        return config('sre.base_url').'/join?'.http_build_query(array_filter([
            'plan' => $plan, 'partner' => 'soldly', 'referrer' => $referrer, 'email' => $email, 'name' => $name, 'return_to' => $returnTo,
        ]));
    }

    /**
     * SRE's packages an agent can order for a listing (Sprint 31.2).
     *
     * @return list<array{id: string, name: string, price_cents: int, summary: string}>
     *
     * @throws PortalUnavailable
     */
    public function packages(): array
    {
        $response = Http::timeout(20)->withToken($this->token())->acceptJson()->get(config('sre.base_url').'/api/partner/v1/packages');
        if (! $response->successful()) {
            throw new PortalUnavailable('socialrealestate.ai is not answering ('.$response->status().').');
        }

        return array_values(array_map(fn (array $p) => [
            'id' => (string) ($p['id'] ?? ''),
            'name' => (string) ($p['name'] ?? ''),
            'price_cents' => (int) ($p['price_cents'] ?? 0),
            'summary' => (string) ($p['summary'] ?? ''),
        ], array_filter((array) $response->json('data', []), 'is_array')));
    }

    /**
     * Orders an SRE package for a listing; SRE invoices the agent directly (Sprint 31.2).
     *
     * @param  array<string, mixed>  $order
     * @return array{id: string, status: string}
     *
     * @throws PortalUnavailable
     */
    public function order(array $order): array
    {
        $response = Http::timeout(20)->withToken($this->token())->acceptJson()->post(config('sre.base_url').'/api/partner/v1/orders', $order);
        if ($response->status() === 422) {
            throw new PortalUnavailable('socialrealestate.ai could not take this order: '.(string) $response->json('message', 'please check the listing.'));
        }
        if (! $response->successful() || ! is_string($response->json('id'))) {
            throw new PortalUnavailable('socialrealestate.ai is not answering ('.$response->status().').');
        }

        return ['id' => (string) $response->json('id'), 'status' => (string) $response->json('status', 'ordered')];
    }

    /**
     * Creates an agent's SRE account, labelled "Soldly agent" (Sprint 31.3). Only called after the
     * agent has agreed.
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed> the account, as section 2's lookup returns it
     *
     * @throws PortalUnavailable
     */
    public function createAccount(array $profile): array
    {
        $response = Http::timeout(20)->withToken($this->token())->acceptJson()->post(config('sre.base_url').'/api/partner/v1/accounts', $profile);
        if ($response->status() === 409) {
            throw new PortalUnavailable('There is already a socialrealestate.ai account with this email. Connect it instead.');
        }
        if (! $response->successful() || ! is_string($response->json('account_id'))) {
            throw new PortalUnavailable('socialrealestate.ai is not answering ('.$response->status().').');
        }

        return (array) $response->json();
    }

    /**
     * Keeps an agent's SRE profile in step with Soldly (Sprint 31.3).
     *
     * @param  array<string, mixed>  $profile
     *
     * @throws PortalUnavailable
     */
    public function updateAccount(string $accountId, array $profile): void
    {
        $response = Http::timeout(20)->withToken($this->token())->acceptJson()->patch(config('sre.base_url').'/api/partner/v1/accounts/'.rawurlencode($accountId), $profile);
        if (! $response->successful() && $response->status() !== 404) {
            throw new PortalUnavailable('socialrealestate.ai is not answering ('.$response->status().').');
        }
    }

    /**
     * SRE's own figures for a month (Sprint 32.1): what it expects from Soldly, by order reference.
     *
     * @return list<array{reference: string, amount_cents: int}>
     *
     * @throws PortalUnavailable
     */
    public function statement(string $period): array
    {
        if (! $this->configured()) {
            throw new PortalUnavailable('socialrealestate.ai is not connected yet. Upload their figures as a CSV instead.');
        }
        $response = Http::timeout(30)->withToken($this->token())->acceptJson()->get(config('sre.base_url').'/api/partner/v1/statements/'.rawurlencode($period));
        if (! $response->successful()) {
            throw new PortalUnavailable('socialrealestate.ai is not answering ('.$response->status().'). Upload their figures as a CSV instead.');
        }

        $lines = [];
        foreach ((array) $response->json('lines', []) as $line) {
            if (is_array($line) && is_string($line['reference'] ?? null) && $line['reference'] !== '') {
                $lines[] = ['reference' => $line['reference'], 'amount_cents' => (int) ($line['amount_cents'] ?? 0)];
            }
        }

        return $lines;
    }

    private function token(): string
    {
        return $this->credentials->token(config('sre.base_url').'/oauth/token', (string) config('sre.client_id'), (string) config('sre.client_secret'));
    }
}
