<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Mobile\FcmClient;
use App\Domain\Mobile\Models\DeviceToken;
use App\Domain\Mobile\PhonePush;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\NativeApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Phone notifications, and the app registering a phone for push (Sprint 15B.2). */
class PhoneNotificationsController extends Controller
{
    public const SESSION_KEY = 'device_token_id';

    public static function routes(): void
    {
        Route::get('settings/notifications', [self::class, 'edit'])->name('notifications.edit');
        Route::put('settings/notifications', [self::class, 'update'])->name('notifications.update');
        Route::delete('settings/notifications/devices/{device}', [self::class, 'forget'])->whereNumber('device')->name('notifications.devices.forget');
        Route::post('app/devices', [self::class, 'register'])->middleware('throttle:20,1')->name('app.devices.register');
    }

    public function edit(Request $request, FcmClient $fcm): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/notifications', [
            'kinds' => collect(PhonePush::KINDS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            'preferences' => PhonePush::preferences($user),
            'devices' => DeviceToken::query()->where('user_id', $user->id)->latest('last_seen_at')->get()->map(fn (DeviceToken $d) => [
                'id' => $d->id,
                'label' => $d->label ?? ($d->platform === 'ios' ? 'iPhone' : 'Android phone'),
                'last_seen' => $d->last_seen_at?->setTimezone('Australia/Sydney')->format('j M Y'),
                'this_one' => $request->session()->get(self::SESSION_KEY) === $d->id,
            ])->values(),
            'push_ready' => $fcm->enabled(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(PhonePush::KINDS) as $kind) {
            $rules["preferences.{$kind}"] = ['required', 'boolean'];
        }
        $data = $request->validate($rules);
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['push_preferences' => array_map('boolval', $data['preferences'])])->save();

        return back()->with('status', 'Phone notifications saved.');
    }

    public function forget(Request $request, DeviceToken $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()?->id, 404);
        $device->delete();

        return back()->with('status', 'That phone will no longer get notifications.');
    }

    /** The app sends its push token after the person allows notifications. Only from inside the app. */
    public function register(Request $request): JsonResponse
    {
        abort_unless(NativeApp::is($request), 404);
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:512'],
            'platform' => ['required', Rule::in(['ios', 'android'])],
            'label' => ['nullable', 'string', 'max:120'],
        ]);
        /** @var User $user */
        $user = $request->user();
        // A token belongs to one phone: if someone else signed in on it before, it moves to this person.
        $device = DeviceToken::query()->updateOrCreate(['token' => $data['token']], [
            'user_id' => $user->id, 'platform' => $data['platform'], 'label' => $data['label'] ?? null, 'last_seen_at' => now(),
        ]);
        $request->session()->put(self::SESSION_KEY, $device->id);

        return response()->json(['ok' => true]);
    }

    /** Signing out on a phone stops its notifications (called from the Logout event). */
    public static function forgetThisPhone(): void
    {
        $id = session()->get(self::SESSION_KEY);
        if (is_int($id)) {
            DeviceToken::query()->whereKey($id)->delete();
            session()->forget(self::SESSION_KEY);
        }
    }
}
