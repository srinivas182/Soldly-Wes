<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Domain\Identity\TwoFactor\TwoFactorService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second step of sign-in for people with two-step login turned on.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $pending = $this->pendingUser($request);
        if ($pending === null) {
            return to_route('login');
        }

        return Inertia::render('auth/two-factor-challenge', [
            'testSite' => TestTwoFactorCode::active(),
            'canTrust' => ! $pending->isPlatformStaff(), // Sprint 62.2: never for HQ staff
            'trustDays' => Devices::TRUST_DAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        $request->validate([
            'code' => ['nullable', 'string', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'required_without:code'],
        ]);

        $key = 'two-factor:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        // The test site's fixed code (demo mode only, Sprint 19.1), then the real checks.
        $code = (string) $request->string('code');
        $valid = match (true) {
            ! $request->filled('recovery_code') && TestTwoFactorCode::matches($code) => true,
            ! $user->hasTwoFactorEnabled() => false,
            $request->filled('recovery_code') => $this->twoFactor->useRecoveryCode($user, (string) $request->string('recovery_code')),
            default => $this->twoFactor->verifyCode($user, $code),
        };

        if (! $valid) {
            RateLimiter::hit($key);
            event(new Failed('web', $user, ['email' => $user->email, 'two_factor' => true]));

            throw ValidationException::withMessages([
                $request->filled('recovery_code') ? 'recovery_code' : 'code' => 'That code is not valid.',
            ]);
        }

        RateLimiter::clear($key);

        $remember = (bool) $request->session()->pull(LoginRequest::SESSION_REMEMBER, false);
        $request->session()->forget(LoginRequest::SESSION_USER);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        if ($request->boolean('trust_device')) {
            app(Devices::class)->trust($user, $request); // Sprint 62.2
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(LoginRequest::SESSION_USER);

        return is_numeric($id) ? User::query()->find((int) $id) : null;
    }
}
