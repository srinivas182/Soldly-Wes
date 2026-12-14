<?php

namespace App\Http\Middleware;

use App\Domain\AgentTools\AgentTools;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\Problem;
use App\Domain\Api\V2\RateLimits;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Listings API access (v1 and v2): a Bearer token from the token endpoint, with the scope this route needs.
 * Limits each partner to its own rate and logs every call for the agency's call log.
 */
class AuthenticateApiClient
{
    public const RATE_PER_MINUTE = 120;

    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $started = microtime(true);
        $token = $request->bearerToken();
        $row = $token !== null ? DB::table('api_tokens')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first() : null;
        $client = $row !== null ? ApiClient::query()->whereKey($row->api_client_id)->first() : null;
        if ($row === null || $client === null || ! $client->isActive()) {
            return $this->error(401, 'invalid_token', 'Send a valid access token: Authorization: Bearer <token>.');
        }

        /** @var list<string> $granted */
        $granted = json_decode((string) $row->scopes, true) ?: [];
        $key = 'api-client:'.$client->id;
        $limit = RateLimits::perMinute($client);
        $response = $this->pass($request, $next, $client, $granted, array_values($scopes), $key, $limit);

        // Every call by a known partner is logged, refused ones included, for the agency's call log.
        $client->forceFill(['last_used_at' => now()])->saveQuietly();
        DB::table('api_request_logs')->insert([
            'api_client_id' => $client->id,
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status' => $response->getStatusCode(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'created_at' => now(),
        ]);
        $remaining = (string) RateLimiter::remaining($key, $limit);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', $remaining);
        $response->headers->set('RateLimit-Limit', (string) $limit);
        $response->headers->set('RateLimit-Remaining', $remaining);
        $response->headers->set('RateLimit-Reset', (string) max(0, RateLimiter::availableIn($key)));
        if ($request->is('api/v1/*')) {
            // v1 is supported for 12 months after v2 (Sprint 13 decision 5).
            $sunset = Carbon::parse((string) config('soldly.api.v1_sunset'));
            $response->headers->set('Deprecation', '@'.Carbon::parse((string) config('soldly.api.v2_launched'))->getTimestamp());
            $response->headers->set('Sunset', $sunset->toRfc7231String());
            $response->headers->set('Link', '<https://'.config('soldly.domains.developers').'/docs/changelog>; rel="deprecation"');
        }

        return $response;
    }

    /**
     * @param  list<string>  $granted
     * @param  list<string>  $needed
     */
    private function pass(Request $request, Closure $next, ApiClient $client, array $granted, array $needed, string $key, int $limit): Response
    {
        // An agency's own API keys work only while its plan includes the API (Sprint 38.2).
        if ($client->agency_id !== null && ! app(AgentTools::class)->planDefault($client->agency_id, 'api')) {
            return $this->error(403, 'plan_feature_off', 'The API is not on this agency\'s plan. The agency can change plan in Billing.');
        }
        foreach ($needed as $scope) {
            if (! in_array($scope, $granted, true)) {
                return $this->error(403, 'insufficient_scope', "This call needs the {$scope} scope. The agency can add it on its Partners and API page.");
            }
        }
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return $this->error(429, 'rate_limited', 'Too many requests; wait a moment.', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        $request->attributes->set('api_client', $client);
        $request->attributes->set('api_scopes', $granted);

        return $next($request);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function error(int $status, string $code, string $message, array $headers = []): Response
    {
        if (request()->is('api/v2/*')) {
            return Problem::response($status, $code, $message, [], $headers + ($status === 401 ? ['WWW-Authenticate' => 'Bearer'] : []));
        }

        return response()->json(['error' => $code, 'message' => $message], $status, $headers + ($status === 401 ? ['WWW-Authenticate' => 'Bearer'] : []));
    }
}
