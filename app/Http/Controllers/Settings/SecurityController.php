<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\Devices\UserDevice;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Security (Sprint 62.2): where you're signed in, sign out one or all, trusted devices. */
class SecurityController extends Controller
{
    public function __construct(private readonly Devices $devices) {}

    public static function routes(): void
    {
        Route::get('settings/security', [self::class, 'edit'])->name('security.edit');
        Route::post('settings/security/devices/{device}/sign-out', [self::class, 'signOut'])->whereNumber('device')->middleware('throttle:30,1')->name('security.device.sign-out');
        Route::post('settings/security/devices/{device}/stop-trusting', [self::class, 'stopTrusting'])->whereNumber('device')->middleware('throttle:30,1')->name('security.device.stop-trusting');
        Route::post('settings/security/sign-out-others', [self::class, 'signOutOthers'])->middleware('throttle:6,1')->name('security.sign-out-others');
    }

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $current = $this->devices->current($user, $request);

        $devices = UserDevice::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->orderByDesc('last_used_at')->limit(50)->get()
            ->map(fn (UserDevice $d) => [
                'id' => $d->id,
                'label' => $d->label(),
                'ip' => $d->ip_address,
                'last_used_at' => $d->last_used_at?->toIso8601String(),
                'first_seen_at' => $d->created_at?->toIso8601String(),
                'trusted_until' => $d->isTrusted() ? $d->trusted_until?->toIso8601String() : null,
                'current' => $current !== null && $current->id === $d->id,
            ])->all();

        return Inertia::render('settings/security', [
            'devices' => array_values($devices),
            'twoFactor' => $user->hasTwoFactorEnabled(),
            'canTrust' => ! $user->isPlatformStaff(),
            'trustDays' => Devices::TRUST_DAYS,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function signOut(Request $request, int $device): RedirectResponse
    {
        $user = $this->user($request);
        $row = $this->own($user, $device);
        $current = $this->devices->current($user, $request);
        abort_if($current !== null && $current->id === $row->id, 422, 'Use Sign out in the menu to sign out of this device.');

        $this->devices->signOut($row);

        return back()->with('status', $row->label().' is signed out.');
    }

    public function stopTrusting(Request $request, int $device): RedirectResponse
    {
        $row = $this->own($this->user($request), $device);
        $this->devices->stopTrusting($row);

        return back()->with('status', $row->label().' will ask for your two-step code again.');
    }

    public function signOutOthers(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $request->validate(['password' => ['required', 'string', 'current_password']]);

        $count = $this->devices->signOutOthers($user, $request);

        return back()->with('status', $count === 0 ? 'You are only signed in here.' : ($count === 1 ? 'Signed out 1 other device.' : "Signed out {$count} other devices."));
    }

    private function own(User $user, int $device): UserDevice
    {
        return UserDevice::query()->where('user_id', $user->id)->whereKey($device)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
