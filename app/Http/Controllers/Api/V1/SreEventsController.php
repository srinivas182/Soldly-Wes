<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Sre\SreEvents;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Signed events from socialrealestate.ai (plan changes, enquiries, daily statistics). */
class SreEventsController extends Controller
{
    public function __invoke(Request $request, SreEvents $events): JsonResponse
    {
        $body = $request->getContent();
        if (! SreEvents::verify($body, $request->header('Soldly-Signature'), (string) config('sre.events_secret'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }
        $eventId = (string) $request->header('Soldly-Event-Id', '');
        /** @var array<string, mixed> $event */
        $event = (array) json_decode($body, true);
        if ($eventId === '' || strlen($eventId) > 80) {
            return response()->json(['error' => 'missing_event_id'], 422);
        }

        return response()->json(['result' => $events->handle($eventId, $event)]);
    }
}
