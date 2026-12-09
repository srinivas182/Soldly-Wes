<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Api\V2\Problem;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Models\Inspection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Open homes and inspections in API v2 (Sprint 13.2): read them with inspections:read; book
 * people in, and cancel those bookings, with inspections:book. Bookings go through the same
 * steps as the listing page: places left, the inbox, reminders and the calendar invitation.
 */
class InspectionsController extends ApiV2Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['listing_id' => ['nullable', 'string', 'max:30'], 'from' => ['nullable', 'date']]);
        [$limit, $cursor] = $this->page($request);
        $listings = $this->listings->scope($this->client($request))->when(isset($data['listing_id']), fn ($q) => $q->where('public_id', strtolower((string) $data['listing_id'])));
        $rows = Inspection::query()->whereIn('listing_id', $listings->select('id'))->where('ends_at', '>=', $data['from'] ?? now())
            ->where('id', '>', $cursor)->with('listing')->orderBy('id')->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return response()->json(['data' => $page->map(fn (Inspection $i) => $this->v2->inspection($i))->values(), 'next_cursor' => $rows->count() > $limit ? (string) $page->last()?->id : null]);
    }

    public function show(Request $request, int $inspection): JsonResponse
    {
        return response()->json(['data' => $this->v2->inspection($this->find($request, $inspection))]);
    }

    public function book(Request $request, int $inspection, Inspections $inspections): JsonResponse
    {
        $model = $this->find($request, $inspection);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'people' => ['nullable', 'integer', 'min:1', 'max:6'],
        ]);
        try {
            $booking = $inspections->book($model, ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null, 'people' => (int) ($data['people'] ?? 1)], 'api');
        } catch (ValidationException $e) {
            return Problem::response(409, 'not_bookable', (string) collect($e->errors())->flatten()->first());
        }
        $booking->forceFill(['api_client_id' => $this->client($request)->id])->save();

        return response()->json(['data' => $this->v2->booking($booking->load('contact'))], 201);
    }

    public function booking(Request $request, int $booking): JsonResponse
    {
        return response()->json(['data' => $this->v2->booking($this->ownBooking($request, $booking))]);
    }

    public function cancelBooking(Request $request, int $booking, Inspections $inspections): JsonResponse
    {
        $model = $this->ownBooking($request, $booking);
        if ($model->status === 'booked') {
            $inspections->cancelBooking($model);
        }

        return response()->json(['data' => $this->v2->booking($model->refresh()->load('contact'))]);
    }

    private function find(Request $request, int $id): Inspection
    {
        return Inspection::query()->whereIn('listing_id', $this->listings->scope($this->client($request))->select('id'))->whereKey($id)->with('listing')->firstOrFail();
    }

    /** Partners see and cancel only the bookings they made. */
    private function ownBooking(Request $request, int $id): InspectionBooking
    {
        return InspectionBooking::query()->where('api_client_id', $this->client($request)->id)->whereKey($id)->with('contact')->firstOrFail();
    }
}
