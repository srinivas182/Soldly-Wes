<?php

namespace App\Domain\Messaging;

use App\Domain\Shared\Aws\SignatureV4;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Amazon SES (v2 API, Sydney) email identities for agencies' own sending domains (Sprint 12.4),
 * signed in-house like the Bedrock client, since packages cannot be added to this project.
 */
class SesIdentities
{
    public function configured(): bool
    {
        return (string) config('soldly.email_domains.key') !== '' && (string) config('soldly.email_domains.secret') !== '';
    }

    /**
     * Create the identity with Easy DKIM. Returns the three DKIM tokens.
     *
     * @return list<string>
     */
    public function create(string $domain): array
    {
        $existing = $this->get($domain);
        if ($existing !== null) {
            return $this->tokens($existing);
        }
        $data = $this->call('POST', '/v2/email/identities', ['EmailIdentity' => $domain, 'DkimSigningAttributes' => ['NextSigningKeyLength' => 'RSA_2048_BIT']]);

        return $this->tokens($data ?? []);
    }

    /**
     * The identity's state, or null when SES doesn't have it.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $domain): ?array
    {
        return $this->call('GET', '/v2/email/identities/'.rawurlencode($domain));
    }

    public function delete(string $domain): void
    {
        $this->call('DELETE', '/v2/email/identities/'.rawurlencode($domain));
    }

    /**
     * @param  array<string, mixed>  $identity
     */
    public function verified(array $identity): bool
    {
        return (bool) ($identity['VerifiedForSendingStatus'] ?? false) && ($identity['DkimAttributes']['Status'] ?? null) === 'SUCCESS';
    }

    /**
     * @param  array<string, mixed>  $identity
     * @return list<string>
     */
    private function tokens(array $identity): array
    {
        $tokens = $identity['DkimAttributes']['Tokens'] ?? [];

        return array_values(array_filter(is_array($tokens) ? $tokens : [], 'is_string'));
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>|null null for 404
     */
    private function call(string $method, string $path, ?array $body = null): ?array
    {
        $region = (string) config('soldly.email_domains.region', 'ap-southeast-2');
        $url = "https://email.{$region}.amazonaws.com{$path}";
        $payload = $body !== null ? (string) json_encode($body, JSON_THROW_ON_ERROR) : '';
        $signer = new SignatureV4((string) config('soldly.email_domains.key'), (string) config('soldly.email_domains.secret'), $region, 'ses');
        $headers = $signer->headers($method, $url, ['content-type' => 'application/json'], $payload);
        $request = Http::timeout(20)->withHeaders($headers);
        $response = match ($method) {
            'POST' => $request->withBody($payload, 'application/json')->post($url),
            'DELETE' => $request->delete($url),
            default => $request->get($url),
        };
        if ($response->status() === 404) {
            return null;
        }
        if ($response->failed()) {
            throw new RuntimeException('Amazon SES answered '.$response->status().': '.mb_substr($response->body(), 0, 200));
        }

        return (array) $response->json();
    }
}
