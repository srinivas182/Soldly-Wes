<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Devices\Devices;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    /**
     * Show the user's password settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/password', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user = $this->authUser($request);
        $user->update([
            'password' => Hash::make($validated['password']),
        ]);
        // Sprint 62.2: a new password signs out every other device.
        $others = app(Devices::class)->signOutOthers($user, $request);

        return back()->with('status', $others > 0 ? 'Password changed. Your other devices were signed out.' : 'Password changed.');
    }
}
