<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Billing\Customers;
use App\Domain\Contact\Phone;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\Brand;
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
            'phone' => $this->authUser($request)->phone, // buyers reach sellers through it, privately (Sprint 26.2)
            // SoldSolo staff cannot delete their own account here (Sprint 20.1).
            'canDelete' => ! $this->authUser($request)->isPlatformStaff(),
            'hasSavedCard' => $this->authUser($request)->stripe_customer_id !== null, // Sprint 48.1
        ]);
    }

    /** "Remove my card": every card saved with Stripe for this person comes off (Sprint 48.1). */
    public function removeCard(Request $request, Customers $customers, AuditLogger $audit): RedirectResponse
    {
        $user = $this->authUser($request);
        $n = $customers->removeCards($user);
        $audit->log('user.cards_removed', $user, [], ['count' => $n], $user);

        return back()->with('status', $n === 0 ? 'No saved card was found.' : 'Your saved card has been removed.');
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // Kept tidy ("0412 345 678") so it reads well and always matches (Sprint 26.2).
        if (array_key_exists('phone', $data)) {
            $data['phone'] = filled($data['phone']) ? Phone::display(Phone::normalise((string) $data['phone'])) : null;
        }
        $this->authUser($request)->fill($data);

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
            throw ValidationException::withMessages(['password' => Brand::name().' staff accounts cannot be deleted here. Ask a super admin to remove your staff access first.']);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
