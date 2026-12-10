<?php

namespace App\Domain\Rental\Handoff;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * PropertyMe and Console Cloud (Sprint 17.4): OAuth client credentials, then the tenant contact,
 * then the tenancy on the property. Both APIs are partner-only; the paths below are configured per
 * provider and confirmed when partner access is granted. Until then available() is false.
 */
class HttpTenancyProvider implements TenancyProvider
{
    /** @var array<string, array{contact: string, tenancy: string}> */
    private const PATHS = [
        'propertyme' => ['contact' => '/v1/contacts', 'tenancy' => '/v1/tenancies'],
        'console' => ['contact' => '/v1/contacts', 'tenancy' => '/v1/agreements'],
    ];

    public function __construct(private readonly string $provider) {}

    public function key(): string
    {
        return $this->provider;
    }

    public function name(): string
    {
        return (string) config("tenancy.providers.{$this->provider}.name");
    }

    public function available(): bool
    {
        $c = (array) config("tenancy.providers.{$this->provider}");

        return filled($c['base_url'] ?? null) && filled($c['client_id'] ?? null) && filled($c['client_secret'] ?? null);
    }

    public function send(array $tenancy): string
    {
        if (! $this->available()) {
            throw new RuntimeException($this->name().' is not connected yet.');
        }
        $base = rtrim((string) config("tenancy.providers.{$this->provider}.base_url"), '/');
        $paths = self::PATHS[$this->provider];
        $http = Http::withToken($this->token($base))->acceptJson()->timeout(20);

        $contact = $http->post($base.$paths['contact'], ['type' => 'tenant', ...$tenancy['tenant']]);
        if (! $contact->successful() || ! is_scalar($contact->json('id'))) {
            throw new RuntimeException($this->name().' did not accept the tenant ('.$contact->status().').');
        }
        $agreement = $http->post($base.$paths['tenancy'], [...$tenancy['tenancy'], 'property' => $tenancy['property'], 'tenant_contact_id' => (string) $contact->json('id')]);
        if (! $agreement->successful() || ! is_scalar($agreement->json('id'))) {
            throw new RuntimeException($this->name().' did not accept the tenancy ('.$agreement->status().').');
        }

        return (string) $agreement->json('id');
    }

    private function token(string $base): string
    {
        return (string) Cache::remember("tenancy-token:{$this->provider}", now()->addMinutes(50), function () use ($base): string {
            $response = Http::asForm()->timeout(20)->post($base.'/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => (string) config("tenancy.providers.{$this->provider}.client_id"),
                'client_secret' => (string) config("tenancy.providers.{$this->provider}.client_secret"),
            ]);
            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new RuntimeException($this->name().' sign-in failed ('.$response->status().').');
            }

            return (string) $response->json('access_token');
        });
    }
}
