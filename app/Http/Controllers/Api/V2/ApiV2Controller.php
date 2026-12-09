<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Api\ApiListings;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\ApiV2;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Shared helpers for the API v2 controllers (Sprint 13.2). */
abstract class ApiV2Controller extends Controller
{
    public function __construct(protected readonly ApiListings $listings, protected readonly ApiV2 $v2) {}

    protected function client(Request $request): ApiClient
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        return $client;
    }

    /**
     * @return list<string>
     */
    protected function scopes(Request $request): array
    {
        /** @var list<string> $scopes */
        $scopes = $request->attributes->get('api_scopes', []);

        return $scopes;
    }

    /**
     * The agencies this partner works for: its own, or those linked to a platform partner.
     *
     * @return list<int>
     */
    protected function agencyIds(ApiClient $client): array
    {
        if ($client->agency_id !== null) {
            return [$client->agency_id];
        }

        return array_values(array_map('intval', DB::table('api_client_grants')->where('api_client_id', $client->id)->whereNotNull('agency_id')->pluck('agency_id')->all()));
    }

    /**
     * A page size and the id to start after, from ?limit= and ?cursor=.
     *
     * @return array{0: int, 1: int}
     */
    protected function page(Request $request, int $default = 50, int $max = 100): array
    {
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:'.$max], 'cursor' => ['nullable', 'integer', 'min:0']]);

        return [(int) ($data['limit'] ?? $default), (int) ($data['cursor'] ?? 0)];
    }
}
