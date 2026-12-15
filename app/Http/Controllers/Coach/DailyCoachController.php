<?php

namespace App\Http\Controllers\Coach;

use App\Domain\Buyer\Models\PushSubscription;
use App\Domain\Buyer\Push\WebPush;
use App\Domain\Coach\Coach;
use App\Domain\Coach\Models\CoachMessage;
use App\Domain\Coach\Models\CoachPref;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The daily coach for agency members (Sprint 42.6): today's tip, settings, phone notifications, agency switch. */
class DailyCoachController extends Controller
{
    public function __construct(private readonly Coach $coach, private readonly CurrentAgency $current) {}

    public static function routes(string $area): void
    {
        Route::get('coach/today', [self::class, 'today'])->defaults('area', $area)->middleware('throttle:30,1')->name('coach.today');
        Route::post('coach/seen', [self::class, 'seen'])->defaults('area', $area)->name('coach.seen');
        Route::get('coach', [self::class, 'show'])->defaults('area', $area)->name('coach.show');
        Route::put('coach', [self::class, 'update'])->defaults('area', $area)->name('coach.update');
        Route::post('coach/push', [self::class, 'subscribe'])->defaults('area', $area)->middleware('throttle:10,1')->name('coach.push');
        Route::delete('coach/push', [self::class, 'unsubscribe'])->defaults('area', $area)->name('coach.push.off');
        Route::put('coach/team', [self::class, 'team'])->defaults('area', $area)->name('coach.team');
    }

    /** Today's tip for the back office, if the coach is on and it hasn't been seen today. */
    public function today(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $pref = CoachPref::for($user->id);
        if ($pref->show === 'off' || ! $this->coach->on($this->current->id())) {
            return response()->json(['tip' => null]);
        }
        $tip = $this->coach->tip($user, $this->current->id());

        return response()->json(['tip' => $tip->seen_at === null ? ['id' => $tip->id, 'text' => $tip->text] : null, 'show' => $pref->show]);
    }

    public function seen(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['id' => ['required', 'integer'], 'show' => ['nullable', Rule::in(['modal', 'card', 'off'])]]);
        CoachMessage::query()->where('user_id', $user->id)->whereKey((int) $data['id'])->update(['seen_at' => now()]);
        if (isset($data['show'])) {
            CoachPref::query()->updateOrCreate(['user_id' => $user->id], ['show' => $data['show']]);
        }

        return response()->json(['ok' => true]);
    }

    public function show(Request $request, WebPush $push): Response
    {
        $user = $this->user($request);
        $agency = $this->current->get();

        return Inertia::render('coach/settings', [
            'area' => (string) $request->route('area'),
            'prefs' => CoachPref::for($user->id)->only(['show', 'push_morning', 'push_evening', 'morning_at', 'evening_at', 'weekends', 'timezone']),
            'timezones' => CoachPref::TIMEZONES,
            'on' => $this->coach->on($agency?->id), 'hqOn' => $this->coach->hqOn(),
            'teamOn' => $agency === null || $agency->coach_on,
            'canManage' => $this->current->role()?->canManageTeam() === true,
            'push' => ['configured' => $push->configured(), 'publicKey' => $push->configured() ? $push->publicKey() : null,
                'devices' => PushSubscription::query()->where('user_id', $user->id)->count()],
            'recent' => CoachMessage::query()->where('user_id', $user->id)->latest('day')->latest('id')->limit(6)->get()
                ->map(fn ($m) => ['kind' => $m->kind, 'text' => $m->text, 'day' => $m->day->format('j M')])->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'show' => ['required', Rule::in(['modal', 'card', 'off'])],
            'push_morning' => ['required', 'boolean'], 'push_evening' => ['required', 'boolean'], 'weekends' => ['required', 'boolean'],
            'morning_at' => ['required', 'date_format:H:i'], 'evening_at' => ['required', 'date_format:H:i', 'after:morning_at'],
            'timezone' => ['required', Rule::in(array_keys(CoachPref::TIMEZONES))],
        ]);
        CoachPref::query()->updateOrCreate(['user_id' => $user->id], $data);

        return back()->with('status', 'Daily coach settings saved.');
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:40'],
        ]);
        if (strlen(WebPush::unb64((string) $data['keys']['p256dh'])) !== 65 || strlen(WebPush::unb64((string) $data['keys']['auth'])) !== 16) {
            return back()->withErrors(['endpoint' => 'This browser sent keys we could not use.']);
        }
        PushSubscription::query()->updateOrCreate(['endpoint_hash' => hash('sha256', (string) $data['endpoint'])], [
            'user_id' => $user->id, 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'], 'label' => 'Daily coach',
        ]);

        return back()->with('status', 'Phone notifications are on for this device.');
    }

    public function unsubscribe(Request $request): RedirectResponse
    {
        PushSubscription::query()->where('user_id', $this->user($request)->id)->delete();

        return back()->with('status', 'Phone notifications are off.');
    }

    /** The principal's switch for the whole team. */
    public function team(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($this->current->role()?->canManageTeam() === true, 403);
        $agency = $this->current->get();
        abort_if($agency === null, 403);
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $agency->forceFill(['coach_on' => (bool) $data['on']])->save();
        $audit->log('coach.team_switched', $agency, [], ['on' => (bool) $data['on']], $this->user($request));

        return back()->with('status', $data['on'] ? 'The daily coach is on for your team.' : 'The daily coach is off for your team.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
