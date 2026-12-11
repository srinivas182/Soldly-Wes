<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            // SoldSolo staff cannot delete their own account here (Sprint 20.1).
            'canDelete' => ! $this->authUser($request)->isPlatformStaff(),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $this->authUser($request)->fill($request->validated());

        if ($this->authUser($request)->isDirty('email')) {
            $this->authUser($request)->email_verified_at = null;
        }

        $this->authUser($request)->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $this->authUser($request);

        // A staff account is removed with `soldly:admin --revoke` first, so the platform is never
        // left without a super admin (Sprint 20.1).
        if ($user->isPlatformStaff()) {
            throw ValidationException::withMessages(['password' => 'SoldSolo staff accounts cannot be deleted here. Ask a super admin to remove your staff access first.']);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
