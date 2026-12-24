<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\TwoFactor\TwoFactorService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Two-step login.
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function edit(Request $request): Response
    {
        $user = $this->authUser($request);
        $settingUp = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;
        $showCodes = $request->session()->get('status') === 'recovery-codes-generated' || $settingUp;

        return Inertia::render('settings/two-factor', [
            'enabled' => $user->hasTwoFactorEnabled(),
            'settingUp' => $settingUp,
            'required' => $user->isPlatformStaff(),
            'qrCodeUri' => $settingUp ? $this->twoFactor->qrCodeUri($user) : null,
            'secret' => $settingUp ? $user->two_factor_secret : null,
            'recoveryCodes' => $showCodes ? ($user->two_factor_recovery_codes ?? []) : [],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->twoFactor->enable($this->authUser($request));

        return to_route('two-factor.edit');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        if (! $this->twoFactor->confirm($this->authUser($request), (string) $request->string('code'))) {
            throw ValidationException::withMessages([
                'code' => 'That code did not match. Check your authenticator app and try again.',
            ]);
        }

        return to_route('two-factor.edit')->with('status', 'two-factor-enabled');
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $this->twoFactor->regenerateRecoveryCodes($this->authUser($request));

        return to_route('two-factor.edit')->with('status', 'recovery-codes-generated');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $this->authUser($request);

        abort_if($user->isPlatformStaff(), 403, 'Platform staff must keep two-step login turned on.');

        $this->twoFactor->disable($user);
        app(Devices::class)->clearTrust($user); // Sprint 62.2

        return to_route('two-factor.edit')->with('status', 'two-factor-disabled');
    }
}
