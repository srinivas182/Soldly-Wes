<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Api\V2\ApiV2;
use App\Domain\Api\V2\Problem;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Sre\SreConnect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Listings and sold results in API v2 (Sprint 13.2). */
class ListingsController extends ApiV2Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:active,under_offer,sold,leased,all'], // all: sold and withdrawn too (Sprint 63.1)
            'listing_type' => ['nullable', 'in:sale,rental'],
            'category' => ['nullable', 'string', 'max:20'],
            'suburb' => ['nullable', 'string', 'max:60'],
            'updated_since' => ['nullable', 'date'],
            'fields' => ['nullable', 'string', 'max:300'],
        ]);
        [$limit, $cursor] = $this->page($request);
        $client = $this->client($request);
        $all = ($data['status'] ?? null) === 'all';
        if ($all && $cursor === 0) {
            // A full read from the start: once every few minutes per connection ("Sync now").
            $key = 'api-full-read:'.$client->id;
            if (RateLimiter::tooManyAttempts($key, 1)) {
                $wait = RateLimiter::availableIn($key);

                return Problem::response(429, 'full_sync_too_soon', 'Everything was read less than '.SreConnect::FULL_SYNC_MINUTES." minutes ago. Try again in {$wait} seconds, or follow /api/v2/changes.", [], ['Retry-After' => (string) $wait]);
            }
            RateLimiter::hit($key, SreConnect::FULL_SYNC_MINUTES * 60);
            $client->forceFill(['full_sync_at' => now()])->saveQuietly();
        }
        $rows = $this->listings->scope($client)
            ->whereIn('status', $all ? SreConnect::statuses() : (isset($data['status']) ? [$data['status']] : array_map(fn ($s) => $s->value, PublicListings::VISIBLE)))
            ->when($all, fn ($q) => $q->whereNotNull('listed_at'))
            ->when(isset($data['listing_type']), fn ($q) => $q->where('listing_type', $data['listing_type']))
            ->when(isset($data['category']), fn ($q) => $q->where('category', $data['category']))
            ->when(isset($data['suburb']), fn ($q) => $q->whereRaw('lower(suburb_name) = ?', [mb_strtolower((string) $data['suburb'])]))
            ->when(isset($data['updated_since']), fn ($q) => $q->where('updated_at', '>=', $data['updated_since']))
            ->where('id', '>', $cursor)->with(['photos', 'agency'])->orderBy('id')->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return response()->json([
            'data' => $page->map(fn (Listing $l) => ApiV2::only($this->v2->listing($l, $this->scopes($request)), $data['fields'] ?? null))->values(),
            'next_cursor' => $rows->count() > $limit ? (string) $page->last()?->id : null,
        ]);
    }

    public function show(Request $request, string $listing): JsonResponse
    {
        $model = $this->listings->scope($this->client($request))->where('public_id', strtolower($listing))->with('agency')->firstOrFail();
        abort_if($model->listed_at === null, 404);
        $status = in_array($model->status, PublicListings::VISIBLE, true) ? 200 : 410;

        return response()->json(['data' => ApiV2::only($this->v2->listing($model, $this->scopes($request)), $request->query('fields') !== null ? (string) $request->query('fields') : null)], $status);
    }

    /** Recent sales for "recently sold" pages: prices only where the seller agreed to show them. */
    public function sold(Request $request): JsonResponse
    {
        $data = $request->validate(['months' => ['nullable', 'integer', 'min:1', 'max:36'], 'suburb' => ['nullable', 'string', 'max:60']]);
        [$limit, $cursor] = $this->page($request);
        $rows = $this->listings->scope($this->client($request))->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])
            ->where('sold_at', '>=', now()->subMonths((int) ($data['months'] ?? 12)))
            ->when(isset($data['suburb']), fn ($q) => $q->whereRaw('lower(suburb_name) = ?', [mb_strtolower((string) $data['suburb'])]))
            ->where('id', '>', $cursor)->with(['photos', 'agency'])->orderBy('id')->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return response()->json([
            'data' => $page->map(fn (Listing $l) => ApiV2::only($this->v2->listing($l, $this->scopes($request)), 'id,status,url,listing_type,property_type,headline,price,address,bedrooms,bathrooms,car_spaces,land_area,photos,agents'))->values(),
            'next_cursor' => $rows->count() > $limit ? (string) $page->last()?->id : null,
        ]);
    }
}
