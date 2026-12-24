<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiListings;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\PartnerEvents;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Listings API v1: listings, one listing, the change feed, and the partner's own status
 * report for a listing.
 */
class ListingsController extends Controller
{
    public function __construct(private readonly ApiListings $listings) {}

    public function index(Request $request): JsonResponse
    {
        $client = $this->client($request);
        $data = $request->validate([
            'status' => ['nullable', 'in:active,under_offer,sold,leased'],
            'listing_type' => ['nullable', 'in:sale,rental'],
            'updated_since' => ['nullable', 'date'],
            'cursor' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = (int) ($data['limit'] ?? 50);
        $query = $this->listings->scope($client)
            ->whereIn('status', isset($data['status']) ? [$data['status']] : array_map(fn ($s) => $s->value, PublicListings::VISIBLE))
            ->when(isset($data['listing_type']), fn ($q) => $q->where('listing_type', $data['listing_type']))
            ->when(isset($data['updated_since']), fn ($q) => $q->where('updated_at', '>=', $data['updated_since']))
            ->when(isset($data['cursor']), fn ($q) => $q->where('id', '>', (int) $data['cursor']))
            ->with(['photos', 'agency'])->orderBy('id')->limit($limit + 1)->get();

        $more = $query->count() > $limit;
        $page = $query->take($limit);

        return response()->json([
            'data' => $page->map(fn (Listing $l) => $this->listings->present($l, $this->scopes($request)))->values(),
            'next_cursor' => $more ? (string) $page->last()?->id : null,
        ]);
    }

    public function show(Request $request, string $listing): JsonResponse
    {
        $model = $this->listings->scope($this->client($request))->where('public_id', strtolower($listing))->with('agency')->first();
        if ($model === null || ! in_array($model->status->value, ['active', 'under_offer', 'sold', 'leased', 'withdrawn', 'off_market', 'archived'], true) || $model->listed_at === null) {
            return response()->json(['error' => 'not_found', 'message' => 'No listing with that id for this partner.'], 404);
        }
        $body = $this->listings->present($model, $this->scopes($request));

        return response()->json(['data' => $body], in_array($model->status, PublicListings::VISIBLE, true) ? 200 : 410);
    }

    /** Every change partners can see, in order, from a cursor. Catch up after downtime. */
    public function changes(Request $request): JsonResponse
    {
        $client = $this->client($request);
        $data = $request->validate(['since' => ['nullable', 'integer', 'min:0'], 'limit' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $since = (int) ($data['since'] ?? 0);
        $limit = (int) ($data['limit'] ?? 100);

        $oldest = (int) DB::table('outbox_events')->min('id');
        if ($since > 0 && $oldest > 0 && $since < $oldest - 1) {
            return response()->json(['error' => 'cursor_expired', 'message' => 'That cursor is older than 30 days. Fetch /listings again, then follow changes from the next_cursor given here.', 'next_cursor' => (string) ($oldest - 1)], 410);
        }

        $ids = $this->listings->scope($client)->withTrashed()->pluck('id', 'id');
        $events = DB::table('outbox_events')->where('aggregate_type', 'listing')->where('id', '>', $since)
            ->whereIn('aggregate_id', $ids)->orderBy('id')->limit($limit)->get();
        $listings = Listing::acrossAgencies()->withTrashed()->whereIn('id', $events->pluck('aggregate_id')->unique())->get()->keyBy('id');

        $out = [];
        $last = $since;
        foreach ($events as $event) {
            $last = (int) $event->id;
            $listing = $listings[$event->aggregate_id] ?? null;
            if ($listing === null) {
                continue;
            }
            $type = PartnerEvents::map((string) $event->event_type, (array) json_decode((string) $event->payload, true), $listing);
            if ($type === null) {
                continue;
            }
            $out[] = ['cursor' => (string) $event->id, 'event_id' => (string) $event->uuid, 'type' => $type, 'listing_id' => $listing->public_id, 'occurred_at' => now()->parse((string) $event->occurred_at)->toIso8601String()];
        }

        return response()->json(['data' => $out, 'next_cursor' => (string) $last, 'more' => $events->count() === $limit]);
    }

    /** The partner reports how the listing is doing on its own site (accepted, live, refused, removed). */
    public function portalStatus(Request $request, string $listing): JsonResponse
    {
        $client = $this->client($request);
        $portalId = $client->portal_id;
        if ($portalId === null) {
            return response()->json(['error' => 'not_a_portal', 'message' => 'Only partners that are also listing destinations report a status.'], 403);
        }
        $model = $this->listings->scope($client)->where('public_id', strtolower($listing))->first();
        if ($model === null) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $data = $request->validate([
            'status' => ['required', 'in:accepted,draft,live,refused,removed'], // draft: stored, waiting for a package (Sprint 63.1)
            'reason' => ['nullable', 'required_if:status,refused', 'string', 'max:500'],
            'ad_url' => ['nullable', 'url:https', 'max:300'],
        ]);
        $state = ListingPortalState::query()->firstOrNew(['listing_id' => $model->id, 'portal_id' => $portalId]);
        $state->forceFill([
            'status' => match ($data['status']) {
                'live' => PortalListingStatus::Live,
                'refused' => PortalListingStatus::Rejected,
                'removed' => PortalListingStatus::Removed,
                'draft' => PortalListingStatus::Draft,
                default => PortalListingStatus::Sending,
            },
            // refused: the reason; draft: what the portal still needs (Sprint 63.1)
            'last_error' => in_array($data['status'], ['refused', 'draft'], true) ? ($data['reason'] ?? null) : null,
            'ad_url' => $data['ad_url'] ?? $state->ad_url,
            'last_live_at' => $data['status'] === 'live' ? now() : $state->last_live_at,
        ])->save();

        return response()->json(['data' => ['listing_id' => $model->public_id, 'status' => $data['status']]]);
    }

    private function client(Request $request): ApiClient
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        return $client;
    }

    /**
     * @return list<string>
     */
    private function scopes(Request $request): array
    {
        /** @var list<string> $scopes */
        $scopes = $request->attributes->get('api_scopes', []);

        return $scopes;
    }
}
