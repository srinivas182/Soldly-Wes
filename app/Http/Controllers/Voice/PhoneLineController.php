<?php

namespace App\Http\Controllers\Voice;

use App\Domain\Contact\Phone;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Models\Listing;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\PhoneLines;
use App\Domain\Voice\VoiceAgent;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** A listing's AI phone line settings (Sprint 16.2), for the seller or the listing's agents. */
class PhoneLineController extends Controller
{
    public function __construct(private readonly PhoneLines $lines, private readonly InspectionAccess $access) {}

    public static function routes(string $area): void
    {
        Route::get('listings/{listing}/phone-line', [self::class, 'show'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->name('listings.phone-line');
        Route::post('listings/{listing}/phone-line', [self::class, 'on'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->middleware('throttle:5,10')->name('listings.phone-line.on');
        Route::put('listings/{listing}/phone-line', [self::class, 'update'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->name('listings.phone-line.update');
        Route::post('listings/{listing}/phone-line/try', [self::class, 'try'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->middleware('throttle:20,1')->name('listings.phone-line.try');
        Route::delete('listings/{listing}/phone-line', [self::class, 'off'])->defaults('area', $area)->where('listing', '[0-9a-z]{26}')->name('listings.phone-line.off');
    }

    public function show(Request $request, string $listing): Response
    {
        $model = $this->listing($request, $listing);
        $line = $this->lines->for($model);

        return Inertia::render('listing/phone-line', [
            'area' => $this->area($request),
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress()],
            'available' => $this->lines->available(),
            'dedicated' => $this->lines->dedicatedAllowed($model),
            'line' => $line === null ? null : [
                'kind' => $line->kind, 'number' => Phone::display($line->number), 'code' => $line->code, 'status' => $line->status,
                'minutes_used' => intdiv($line->seconds_used, 60), 'minutes_limit' => $line->minutes_limit,
                'transfer_enabled' => $line->transfer_enabled, 'transfer_to' => Phone::display($line->transfer_to), 'hours' => $line->transfer_hours ?? ['from' => '09:00', 'to' => '18:00', 'days' => [1, 2, 3, 4, 5, 6, 7]],
            ],
            'calls' => $line === null ? [] : Conversation::query()->where('listing_id', $model->id)->whereHas('messages', fn ($q) => $q->where('channel', 'voice'))->with('contact')->latest('last_message_at')->limit(10)->get()
                ->map(fn ($c) => ['id' => $c->id, 'who' => $c->contact?->displayName() ?? 'Caller', 'at' => $c->last_message_at?->toIso8601String()])->values(),
        ]);
    }

    public function on(Request $request, string $listing): RedirectResponse
    {
        $line = $this->lines->turnOn($this->listing($request, $listing), $this->user($request));

        return back()->with('status', 'Your phone line is on: '.$line->display().'.');
    }

    public function update(Request $request, string $listing): RedirectResponse
    {
        $data = $request->validate([
            'transfer_enabled' => ['required', 'boolean'], 'transfer_to' => ['nullable', 'string', 'max:20'],
            'from' => ['required', 'date_format:H:i'], 'to' => ['required', 'date_format:H:i', 'after:from'], 'days' => ['required', 'array', 'min:1'], 'days.*' => ['integer', 'between:1,7'],
        ]);
        $this->lines->update($this->line($request, $listing), ['transfer_enabled' => (bool) $data['transfer_enabled'], 'transfer_to' => $data['transfer_to'] ?? null,
            'from' => (string) $data['from'], 'to' => (string) $data['to'], 'days' => array_values(array_map('intval', (array) $data['days']))], $this->user($request));

        return back()->with('status', 'Saved.');
    }

    public function off(Request $request, string $listing): RedirectResponse
    {
        $this->lines->turnOff($this->line($request, $listing), $this->user($request));

        return back()->with('status', 'Your phone line is off. Callers hear that the line isn\'t in use.');
    }

    /** "Try your line": what a caller would hear. */
    public function try(Request $request, string $listing, VoiceAgent $agent): JsonResponse
    {
        $data = $request->validate(['speech' => ['required', 'string', 'max:300']]);

        return response()->json($agent->preview($this->line($request, $listing), (string) $data['speech']));
    }

    private function line(Request $request, string $listing): ListingPhoneLine
    {
        return $this->lines->for($this->listing($request, $listing)) ?? abort(404);
    }

    private function listing(Request $request, string $listing): Listing
    {
        return $this->access->listings($this->user($request), $this->area($request))->where('public_id', $listing)->firstOrFail();
    }

    private function area(Request $request): string
    {
        return (string) $request->route('area');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
