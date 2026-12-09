<?php

namespace App\Http\Middleware;

use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\Problem;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates in API v2 take an Idempotency-Key: retrying with the same key and body returns the
 * first answer instead of making a second enquiry or booking. Keys last 24 hours (Sprint 13.2).
 */
class ApiIdempotency
{
    public const HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get('Idempotency-Key');
        /** @var ApiClient|null $client */
        $client = $request->attributes->get('api_client');
        if ($key === null || $client === null) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $key)) {
            return Problem::response(400, 'bad_idempotency_key', 'Idempotency-Key must be 1 to 80 letters, digits, dots, dashes, colons or underscores.');
        }
        $hash = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent());
        DB::table('api_idempotency_keys')->where('created_at', '<', now()->subHours(self::HOURS))->delete();
        $seen = DB::table('api_idempotency_keys')->where('api_client_id', $client->id)->where('key', $key)->first();
        if ($seen !== null) {
            if ($seen->request_hash !== $hash) {
                return Problem::response(422, 'idempotency_key_reused', 'That Idempotency-Key was used for a different request. Use a new key for each new request.');
            }

            return response((string) $seen->body, (int) $seen->status, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
        }
        $response = $next($request);
        if ($response->getStatusCode() < 500) {
            DB::table('api_idempotency_keys')->insertOrIgnore([
                'api_client_id' => $client->id, 'key' => $key, 'request_hash' => $hash, 'status' => $response->getStatusCode(),
                'body' => (string) $response->getContent(), 'created_at' => now(),
            ]);
        }

        return $response;
    }
}
