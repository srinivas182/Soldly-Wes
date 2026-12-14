<?php

namespace App\Http\Controllers;

use App\Domain\Mcs\McsPartner;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Build your idea with MCS": the card, the page, Idea check and Recommend MCS (Sprint 35.3). */
class McsController extends Controller
{
    public function __construct(private readonly McsPartner $mcs, private readonly CurrentAgency $current) {}

    /** Inside the agency and agent groups. */
    public static function routes(string $area): void
    {
        Route::get('mcs', [self::class, 'show'])->defaults('area', $area)->name('mcs');
        Route::post('mcs/events', [self::class, 'event'])->defaults('area', $area)->middleware('throttle:60,1')->name('mcs.events');
        Route::post('mcs/idea-check', [self::class, 'ideaCheck'])->defaults('area', $area)->middleware('throttle:10,1')->name('mcs.idea-check');
    }

    /** Public: a Recommend MCS link, and booking webhooks from Calendly or GoHighLevel. */
    public static function publicRoutes(): void
    {
        Route::get('mcs/r/{ref}', [self::class, 'referral'])->where('ref', '[a-z0-9]{8}')->middleware('throttle:60,1')->name('mcs.referral');
        Route::post('webhooks/mcs/booking/{secret}', [self::class, 'booking'])->where('secret', '[A-Za-z0-9]{32,64}')->middleware('throttle:120,1')->name('webhooks.mcs.booking');
    }

    public function show(Request $request, string $area): Response
    {
        $user = $this->authUser($request);
        $s = $this->mcs->settings();
        $this->mcs->record($user, $this->current->get()?->id, 'opened');

        return Inertia::render('mcs/show', [
            'area' => $area,
            'about' => (string) $s['about'],
            'case_studies' => array_values(array_filter(array_map('trim', explode("\n", (string) $s['case_studies'])))),
            'promise' => (string) $s['promise'],
            'website' => (string) $s['website'],
            'logo' => is_string($s['logo']) ? $s['logo'] : null,
            'can_book' => $this->mcs->bookingUrl($user, false) !== null,
            'referral_url' => rtrim((string) config('app.url'), '/').'/mcs/r/'.$this->mcs->refFor($user),
            'referrals' => [
                'clicks' => DB::table('mcs_events')->where('user_id', $user->id)->where('event', 'referral_click')->count(),
                'booked' => DB::table('mcs_events')->where('user_id', $user->id)->where('event', 'referral_booked')->count(),
            ],
            'opted_out' => $user->mcs_opted_out_at !== null,
        ]);
    }

    /** The card was shown, put off, turned off, or "Book" was pressed (which returns the booking link). */
    public function event(Request $request, string $area): JsonResponse
    {
        $data = $request->validate(['event' => ['required', Rule::in(['shown', 'later', 'never', 'book_clicked', 'show_again'])], 'card_id' => ['nullable', 'integer'],
            'profile_id' => ['nullable', 'integer'], 'share' => ['boolean']]);
        $user = $this->authUser($request);
        if ($data['event'] === 'show_again') {
            $user->forceFill(['mcs_opted_out_at' => null])->save();

            return response()->json(['ok' => true]);
        }
        $cardId = isset($data['card_id']) && DB::table('mcs_cards')->where('id', $data['card_id'])->exists() ? (int) $data['card_id'] : null;
        $this->mcs->record($user, $this->current->get()?->id, (string) $data['event'], $cardId, $data['event'] === 'book_clicked' ? ['shared' => (bool) ($data['share'] ?? false)] : [],
            isset($data['profile_id']) ? (int) $data['profile_id'] : null);

        return response()->json([
            'ok' => true,
            'url' => $data['event'] === 'book_clicked' ? $this->mcs->bookingUrl($user, (bool) ($data['share'] ?? false)) : null,
        ]);
    }

    public function ideaCheck(Request $request, string $area): JsonResponse
    {
        $data = $request->validate(['idea' => ['required', 'string', 'min:20', 'max:1500']]);
        $user = $this->authUser($request);
        $result = $this->mcs->ideaCheck($user, (string) $data['idea']);
        $this->mcs->record($user, $this->current->get()?->id, 'idea_check', null, ['status' => $result['status']]);

        return response()->json($result);
    }

    public function referral(string $ref): RedirectResponse
    {
        $owner = User::query()->where('mcs_ref', $ref)->first();
        if ($owner !== null) {
            $this->mcs->record($owner, null, 'referral_click');
        }
        $s = $this->mcs->settings();
        $base = (string) ($s['booking_url'] !== '' ? $s['booking_url'] : $s['website']);

        return redirect()->away($base.(str_contains($base, '?') ? '&' : '?').http_build_query(['utm_source' => 'soldsolo', 'utm_medium' => 'referral', 'utm_content' => $ref]));
    }

    public function booking(Request $request, string $secret): JsonResponse
    {
        abort_unless(hash_equals($this->mcs->webhookSecret(), $secret), 404);
        $this->mcs->booked((array) $request->json()->all());

        return response()->json(['ok' => true]);
    }
}
