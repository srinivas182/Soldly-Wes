<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/** Asks Domain for an access token with the client ID and secret. */
class DomainApiTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        if (! filled(config('valuation.domain.client_id')) || ! filled(config('valuation.domain.client_secret'))) {
            return ['ok' => false, 'message' => 'Add the client ID and secret first, and save.'];
        }
        $url = (string) config('valuation.domain.token_url');
        if (Demo::enabled() && ! Demo::mayReach('POST', (string) parse_url($url, PHP_URL_HOST))) {
            return ['ok' => true, 'message' => 'Demo mode: Domain is not contacted, so the keys were not checked.'];
        }
        $response = Http::asForm()->timeout(15)->withBasicAuth((string) config('valuation.domain.client_id'), (string) config('valuation.domain.client_secret'))
            ->post($url, ['grant_type' => 'client_credentials', 'scope' => 'api_properties_read api_addresslocators_read']);

        return $response->successful() && is_string($response->json('access_token'))
            ? ['ok' => true, 'message' => 'Domain accepted the client ID and secret.']
            : ['ok' => false, 'message' => 'Domain did not accept the client ID and secret ('.$response->status().'): '.mb_substr((string) $response->json('error', ''), 0, 120)];
    }
}
