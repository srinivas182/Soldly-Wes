<?php

namespace App\Domain\Verification;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * ConnectID (Australian Payments Plus): buyers verify their identity with their own bank. SoldSolo is
 * the relying party. The flow is FAPI 2.0 style:
 *
 * 1. the buyer picks their bank from the ConnectID participants list;
 * 2. a signed request object (PS256) is pushed to the bank (PAR) over mutual TLS, with a client
 *    assertion (private_key_jwt);
 * 3. the buyer approves at their bank, which redirects back with a code;
 * 4. the code is swapped for an ID token, whose signature is checked against the bank's keys.
 *
 * Only the verified name and date of birth come back; SoldSolo keeps the name and birth year.
 */
class ConnectIdClient
{
    public function configured(): bool
    {
        $c = (array) config('verification.connectid');

        return ($c['client_id'] ?? null) && ($c['participants_uri'] ?? null) && $this->signingKey() !== null;
    }

    /**
     * The banks a buyer can choose.
     *
     * @return list<array{id: string, name: string, logo: string|null}>
     */
    public function banks(): array
    {
        return array_values(array_map(fn (array $s) => ['id' => $s['id'], 'name' => $s['name'], 'logo' => $s['logo']], $this->servers()));
    }

    /**
     * Pushes the authorisation request to the bank and returns where to send the buyer.
     *
     * @param  array{state: string, nonce: string, verifier: string}  $session
     */
    public function start(string $serverId, array $session): string
    {
        $server = $this->server($serverId);
        $meta = $this->discovery($server['discovery']);
        $c = (array) config('verification.connectid');
        $clientId = (string) $c['client_id'];
        $request = Jws::sign([
            'iss' => $clientId,
            'aud' => $meta['issuer'],
            'iat' => time(),
            'nbf' => time() - 10,
            'exp' => time() + 300,
            'jti' => (string) Str::uuid(),
            'client_id' => $clientId,
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'scope' => 'openid',
            'state' => $session['state'],
            'nonce' => $session['nonce'],
            'code_challenge' => Jws::b64(hash('sha256', $session['verifier'], true)),
            'code_challenge_method' => 'S256',
            'purpose' => (string) ($c['purpose'] ?? 'Verify your identity for your offer'),
            'claims' => ['id_token' => [
                'given_name' => ['essential' => true],
                'family_name' => ['essential' => true],
                'birthdate' => ['essential' => true],
                'txn' => ['essential' => true],
            ]],
        ], (string) $this->signingKey(), (string) $c['signing_kid'], 'PS256', 'oauth-authz-req+jwt');

        $response = $this->http()->asForm()->post((string) ($meta['mtls_endpoint_aliases']['pushed_authorization_request_endpoint'] ?? $meta['pushed_authorization_request_endpoint']), [
            'client_id' => $clientId,
            'request' => $request,
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $this->assertion((string) $meta['issuer']),
        ]);
        if (! $response->successful() || ! is_string($response->json('request_uri'))) {
            throw new RuntimeException('The bank did not accept the request ('.$response->status().').');
        }

        return $meta['authorization_endpoint'].'?'.http_build_query(['client_id' => $clientId, 'request_uri' => $response->json('request_uri')]);
    }

    /**
     * Swaps the code for the ID token and checks it.
     *
     * @param  array{state: string, nonce: string, verifier: string}  $session
     * @return array{given_name: string|null, family_name: string|null, birth_year: int|null, txn: string|null, bank: string}
     */
    public function finish(string $serverId, string $code, array $session): array
    {
        $server = $this->server($serverId);
        $meta = $this->discovery($server['discovery']);
        $response = $this->http()->asForm()->post((string) ($meta['mtls_endpoint_aliases']['token_endpoint'] ?? $meta['token_endpoint']), [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'code_verifier' => $session['verifier'],
            'client_id' => (string) config('verification.connectid.client_id'),
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $this->assertion((string) $meta['issuer']),
        ]);
        $idToken = $response->json('id_token');
        if (! $response->successful() || ! is_string($idToken)) {
            throw new RuntimeException('The bank did not confirm the identity ('.$response->status().').');
        }
        $claims = Jws::verify($idToken, $this->jwks((string) $meta['jwks_uri']));
        $aud = (array) ($claims['aud'] ?? []);
        if (($claims['iss'] ?? null) !== $meta['issuer'] || ! in_array(config('verification.connectid.client_id'), $aud, true)
            || ($claims['nonce'] ?? null) !== $session['nonce'] || (int) ($claims['exp'] ?? 0) < time() - 60) {
            throw new RuntimeException('The identity token is not for this request.');
        }
        $birthdate = is_string($claims['birthdate'] ?? null) ? $claims['birthdate'] : null;

        return [
            'given_name' => is_string($claims['given_name'] ?? null) ? $claims['given_name'] : null,
            'family_name' => is_string($claims['family_name'] ?? null) ? $claims['family_name'] : null,
            'birth_year' => $birthdate !== null && preg_match('/^(\d{4})/', $birthdate, $m) === 1 ? (int) $m[1] : null,
            'txn' => is_string($claims['txn'] ?? null) ? $claims['txn'] : null,
            'bank' => $server['name'],
        ];
    }

    public function redirectUri(): string
    {
        return (string) (config('verification.connectid.redirect_uri') ?: url('/verification/connectid/callback'));
    }

    /**
     * @return array<string, array{id: string, name: string, logo: string|null, discovery: string}>
     */
    private function servers(): array
    {
        return Cache::remember('connectid:servers', 3600, function (): array {
            $response = $this->http()->get((string) config('verification.connectid.participants_uri'));
            $servers = [];
            foreach ((array) $response->json() as $org) {
                foreach ((array) ($org['AuthorisationServers'] ?? []) as $s) {
                    $id = (string) ($s['AuthorisationServerId'] ?? '');
                    $discovery = (string) ($s['OpenIDDiscoveryDocument'] ?? '');
                    if ($id === '' || $discovery === '') {
                        continue;
                    }
                    $servers[$id] = ['id' => $id, 'name' => (string) ($s['CustomerFriendlyName'] ?? $org['OrganisationName'] ?? 'Bank'), 'logo' => $s['CustomerFriendlyLogoUri'] ?? null, 'discovery' => $discovery];
                }
            }
            uasort($servers, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

            return $servers;
        });
    }

    /**
     * @return array{id: string, name: string, logo: string|null, discovery: string}
     */
    private function server(string $id): array
    {
        return $this->servers()[$id] ?? throw new RuntimeException('That bank is not available.');
    }

    /**
     * @return array<string, mixed>
     */
    private function discovery(string $url): array
    {
        return Cache::remember('connectid:discovery:'.sha1($url), 3600, fn () => (array) $this->http()->get($url)->throw()->json());
    }

    /**
     * @return array{keys?: list<array<string, mixed>>}
     */
    private function jwks(string $url): array
    {
        return Cache::remember('connectid:jwks:'.sha1($url), 600, fn () => (array) $this->http()->get($url)->throw()->json());
    }

    private function assertion(string $audience): string
    {
        $clientId = (string) config('verification.connectid.client_id');

        return Jws::sign(['iss' => $clientId, 'sub' => $clientId, 'aud' => $audience, 'iat' => time(), 'exp' => time() + 120, 'jti' => (string) Str::uuid()],
            (string) $this->signingKey(), (string) config('verification.connectid.signing_kid'));
    }

    /** Mutual TLS with the transport certificate ConnectID issued to SoldSolo. */
    private function http(): PendingRequest
    {
        $c = (array) config('verification.connectid');
        $options = [];
        if (($c['transport_cert'] ?? null) && ($c['transport_key'] ?? null)) {
            $options['cert'] = (string) $c['transport_cert'];
            $options['ssl_key'] = (string) $c['transport_key'];
        }
        if ($c['ca_cert'] ?? null) {
            $options['verify'] = (string) $c['ca_cert'];
        }

        return Http::withOptions($options)->timeout(20)->acceptJson();
    }

    private function signingKey(): ?string
    {
        $key = (string) config('verification.connectid.signing_key');
        if ($key === '') {
            return null;
        }
        if (str_contains($key, 'PRIVATE KEY')) {
            return $key;
        }

        return is_readable($key) ? (string) file_get_contents($key) : null;
    }
}
