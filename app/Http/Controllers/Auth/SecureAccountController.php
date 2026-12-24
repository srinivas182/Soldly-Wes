<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\Devices\UserDevice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Security\SecurityAlerts;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "This wasn't me – secure my account" from the new-device email (Sprint 62.2). The link is signed
 * and opens a confirm page, so an email scanner following links can't trigger it.
 */
class SecureAccountController extends Controller
{
    public static function routes(): void
    {
        Route::get('account/secure/{device}', [self::class, 'show'])->whereNumber('device')->middleware(['signed', 'throttle:20,1'])->name('account.secure');
        Route::post('account/secure/{device}', [self::class, 'secure'])->whereNumber('device')->middleware(['signed', 'throttle:6,1'])->name('account.secure.confirm');
    }

    public function show(Request $request, int $device): Response
    {
        $row = UserDevice::query()->findOrFail($device);

        return Inertia::render('auth/secure-account', [
            'device' => $row->label(),
            'when' => ($row->created_at ?? now())->timezone('Australia/Sydney')->format('j M Y, g:i a'),
            'ip' => $row->ip_address,
            'confirmUrl' => $request->fullUrl(),
            'done' => false,
        ]);
    }

    public function secure(Request $request, int $device, Devices $devices, AuditLogger $audit, SecurityAlerts $alerts): Response
    {
        $row = UserDevice::query()->with('user')->findOrFail($device);
        $user = $row->user;

        $devices->signOutEverywhere($user);
        Password::broker()->sendResetLink(['email' => $user->email]);
        $audit->log('auth.account_secured', $user, [], ['device' => $row->label(), 'ip' => $row->ip_address], $user);
        $alerts->raise('account_secured', "{$user->email} said a sign-in on {$row->label()} (IP {$row->ip_address}) wasn't them. Every device was signed out and a new-password link was sent.", "secured:{$user->id}");

        if (Auth::guard('web')->id() === $user->id) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return Inertia::render('auth/secure-account', [
            'device' => $row->label(),
            'when' => null,
            'ip' => null,
            'confirmUrl' => null,
            'done' => true,
        ]);
    }
}
