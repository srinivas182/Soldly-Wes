<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/** Asks Meta for an app access token with the App ID and secret. */
class MetaTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        if (! filled(config('campaigns.meta.app_id')) || ! filled(config('campaigns.meta.app_secret'))) {
            return ['ok' => false, 'message' => 'Add the App ID and secret first, and save.'];
        }
        $url = rtrim((string) config('campaigns.meta.graph'), '/').'/oauth/access_token';
        if (Demo::enabled() && ! Demo::mayReach('GET', (string) parse_url($url, PHP_URL_HOST))) {
            return ['ok' => true, 'message' => 'Demo mode: Meta is not contacted, so the App ID and secret were not checked.'];
        }
        $response = Http::timeout(15)->get($url, ['client_id' => (string) config('campaigns.meta.app_id'), 'client_secret' => (string) config('campaigns.meta.app_secret'), 'grant_type' => 'client_credentials']);

        return $response->successful() && is_string($response->json('access_token'))
            ? ['ok' => true, 'message' => 'Meta accepted the App ID and secret.']
            : ['ok' => false, 'message' => 'Meta did not accept the App ID and secret: '.mb_substr((string) $response->json('error.message', (string) $response->status()), 0, 160)];
    }
}
