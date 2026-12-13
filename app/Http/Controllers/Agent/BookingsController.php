<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Booking\Booking;
use App\Domain\Booking\Bookings;
use App\Domain\Booking\BookingSlots;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Performance\LeadBriefs;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The agent's booking times and the bookings people made (Sprint 33.3). */
class BookingsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly BookingSlots $slots, private readonly Bookings $bookings) {}

    public static function routes(): void
    {
        Route::get('bookings', [self::class, 'index'])->name('bookings.index');
        Route::put('bookings/settings', [self::class, 'settings'])->name('bookings.settings');
        Route::post('bookings/{booking}/cancel', [self::class, 'cancel'])->whereNumber('booking')->name('bookings.cancel');
        Route::post('bookings/{booking}/mark', [self::class, 'mark'])->whereNumber('booking')->name('bookings.mark');
    }

    public function index(Request $request): Response
    {
        $agencyId = $this->agencyId();
        $user = $this->authUser($request);
        $setting = $this->slots->settings($agencyId, $user->id);
        $site = AgentSite::query()->where('agency_id', $agencyId)->where('user_id', $user->id)->first();
        $storefront = Storefront::query()->where('agency_id', $agencyId)->first();
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return Inertia::render('areas/agent/bookings', [
            'settings' => $setting->only(['enabled', 'kinds', 'hours', 'buffer_minutes', 'travel_minutes', 'notice_hours', 'days_ahead', 'video_link', 'timezone']),
            'kinds' => Booking::KINDS,
            'link' => $site !== null && $site->published && $storefront !== null ? $scheme.'://'.$storefront->host().$site->path().'/book' : null,
            'upcoming' => Booking::query()->with('contact')->where('agency_id', $agencyId)->where('user_id', $user->id)
                ->where(fn ($q) => $q->where('starts_at', '>=', now()->subDay())->orWhere(fn ($q) => $q->where('status', 'booked')->where('starts_at', '>=', now()->subDays(7))))
                ->orderBy('starts_at')->limit(100)->get()->map(fn (Booking $b) => [
                    'id' => $b->id, 'kind' => $b->label(), 'when' => $this->bookings->when($b), 'starts_at' => $b->starts_at->toIso8601String(), 'past' => $b->starts_at->isPast(),
                    'status' => $b->status, 'name' => $b->contact->displayName(), 'contact_id' => $b->contact_id, 'address' => $b->address, 'notes' => $b->notes,
                    'mobile' => $b->contact->mobile, 'conversation_id' => $b->conversation_id,
                    'brief' => app(LeadBriefs::class)->present('booking', $b->id), // Sprint 33.7
                ])->values(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'kinds' => ['array'], 'kinds.*' => [Rule::in(array_keys(Booking::KINDS))],
            'hours' => ['required', 'array'],
            'hours.*' => ['array', 'max:3'],
            'hours.*.*' => ['array', 'size:2'],
            'hours.*.*.*' => ['string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'travel_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'notice_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'days_ahead' => ['required', 'integer', 'min:1', 'max:90'],
            'video_link' => ['nullable', 'url', 'max:255', 'starts_with:https://'],
        ], ['hours.*.*.*.regex' => 'Use times like 09:00.', 'video_link.starts_with' => 'Use your meeting room link, starting with https://']);
        $hours = [];
        foreach (range(1, 7) as $d) {
            $hours[(string) $d] = [];
            foreach ((array) ($data['hours'][(string) $d] ?? $data['hours'][$d] ?? []) as $range) {
                if ($range[0] < $range[1]) {
                    $hours[(string) $d][] = [$range[0], $range[1]];
                }
            }
        }
        $this->slots->settings($this->agencyId(), $this->authUser($request)->id)->forceFill([...$data, 'kinds' => array_values(array_unique($data['kinds'] ?? [])), 'hours' => $hours])->save();

        return back()->with('status', 'Your booking times are saved.');
    }

    public function cancel(Request $request, int $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->bookings->cancel($this->find($request, $booking), 'agent', $data['reason'] ?? null);

        return back()->with('status', 'Cancelled. They’ve been told.');
    }

    public function mark(Request $request, int $booking): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['completed', 'no_show'])]]);
        $this->bookings->mark($this->find($request, $booking), (string) $data['status']);

        return back();
    }

    private function find(Request $request, int $id): Booking
    {
        return Booking::query()->with(['contact', 'agent'])->where('agency_id', $this->agencyId())->where('user_id', $this->authUser($request)->id)->findOrFail($id);
    }

    private function agencyId(): int
    {
        return $this->current->id() ?? abort(404);
    }
}
