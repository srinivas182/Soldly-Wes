<?php

namespace App\Domain\Syndication\Connectors;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** OAuth 2.0 client-credentials tokens for portal APIs, cached until shortly before they expire. */
class ClientCredentials
{
    /**
     * @throws PortalUnavailable
     */
    public function token(string $tokenUrl, string $clientId, string $secret, ?string $scope = null): string
    {
        $key = 'portal-token:'.md5($tokenUrl.$clientId.$scope);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached;
        }

        $response = Http::asForm()->timeout(20)->withBasicAuth($clientId, $secret)
            ->post($tokenUrl, array_filter(['grant_type' => 'client_credentials', 'scope' => $scope]));
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new PortalUnavailable('Could not sign in to the portal ('.$response->status().').');
        }
        $token = (string) $response->json('access_token');
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }
}
