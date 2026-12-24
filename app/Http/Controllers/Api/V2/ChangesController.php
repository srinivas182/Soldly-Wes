<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Api\V2\Problem;
use App\Domain\Api\V2\V2Events;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One change feed for every resource in API v2 (Sprint 13.2): listings, enquiries, inspections,
 * bookings and agents, each only when the partner's scopes allow it. Cursors are outbox ids and
 * last 30 days.
 */
class ChangesController extends ApiV2Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $client = $this->client($request);
        $data = $request->validate(['since' => ['nullable', 'integer', 'min:0'], 'limit' => ['nullable', 'integer', 'min:1', 'max:500'], 'resource' => ['nullable', 'in:listing,enquiry,inspection,booking,agent']]);
        $since = (int) ($data['since'] ?? 0);
        $limit = (int) ($data['limit'] ?? 100);
        $oldest = (int) DB::table('outbox_events')->min('id');
        if ($since > 0 && $oldest > 0 && $since < $oldest - 1) {
            return Problem::response(410, 'cursor_expired', 'That cursor is older than 30 days. Read the resources again, then follow changes from next_cursor.', ['next_cursor' => (string) ($oldest - 1)]);
        }
        $agencies = $this->agencyIds($client);
        $sellerListings = $client->agency_id === null ? $this->listings->scope($client)->withTrashed()->whereNull('agency_id')->pluck('id')->all() : [];
        // An agent's own connection (Sprint 63.1): only that agent's listings, nothing else of the agency's.
        $agentListings = $client->user_id !== null ? $this->listings->scope($client)->withTrashed()->pluck('id')->all() : null;
        $events = DB::table('outbox_events')->where('id', '>', $since)->whereIn('aggregate_type', V2Events::AGGREGATES)
            ->when($agentListings !== null, fn ($q) => $q->where('aggregate_type', 'listing')->whereIn('aggregate_id', $agentListings ?? []))
            ->when($agentListings === null, fn ($q) => $q->where(fn ($q) => $q->whereIn('agency_id', $agencies)->orWhere(fn ($q) => $q->where('aggregate_type', 'listing')->whereIn('aggregate_id', $sellerListings))))
            ->orderBy('id')->limit($limit)->get();

        $out = [];
        $last = $since;
        foreach ($events as $event) {
            $last = (int) $event->id;
            $described = V2Events::describe((string) $event->aggregate_type, (int) $event->aggregate_id, (string) $event->event_type, (array) json_decode((string) $event->payload, true));
            if ($described === null || ! V2Events::allowed($described['type'], $this->scopes($request)) || (isset($data['resource']) && $described['resource'] !== $data['resource'])) {
                continue;
            }
            $out[] = [
                'cursor' => (string) $event->id, 'event_id' => (string) $event->uuid, 'type' => $described['type'], 'resource' => $described['resource'], 'id' => $described['id'],
                'listing_id' => $described['listing']?->public_id, 'occurred_at' => Carbon::parse((string) $event->occurred_at)->toIso8601String(),
            ];
        }

        return response()->json(['data' => $out, 'next_cursor' => (string) $last, 'more' => $events->count() === $limit]);
    }
}
