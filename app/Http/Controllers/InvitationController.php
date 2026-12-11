<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Onboarding\TeamInvitations;
use App\Http\Middleware\SetCurrentAgency;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accepting a team invitation. Someone already on SoldSolo signs in with the invited email;
 * someone new sets a name and password here (the link proves they own the inbox).
 */
class InvitationController extends Controller
{
    public function __construct(private readonly TeamInvitations $invitations) {}

    public function show(Request $request, string $token): Response
    {
        $invitation = $this->find($token);
        $user = $request->user();
        if ($user === null && $invitation?->isPending() === true) {
            // After signing in, come back here to accept.
            $request->session()->put('url.intended', url('/invitations/'.$token));
        }

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'valid' => $invitation?->isPending() === true,
            'agency' => $invitation?->agency->name,
            'role' => $invitation?->role->label(),
            'email' => $invitation?->email,
            'hasAccount' => $invitation !== null && User::query()->where('email', $invitation->email)->exists(),
            'signedInAs' => $user instanceof User ? $user->email : null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->find($token);
        abort_if($invitation === null, 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $this->invitations->accept($invitation, $user);
        $request->session()->put(SetCurrentAgency::SESSION_KEY, $invitation->agency_id);

        return redirect($invitation->role->canManageSettings() ? '/agency' : '/agent')->with('status', 'invitation-accepted');
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->find($token);
        abort_if($invitation === null || ! $invitation->isPending(), 404);
        abort_if(User::query()->where('email', $invitation->email)->exists(), 409, 'Please sign in to accept.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $invitation->email,
            'password' => Hash::make($data['password']),
        ]);
        $this->invitations->accept($invitation, $user);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(SetCurrentAgency::SESSION_KEY, $invitation->agency_id);

        return redirect($invitation->role->canManageSettings() ? '/agency' : '/agent')->with('status', 'invitation-accepted');
    }

    private function find(string $token): ?AgencyInvitation
    {
        return strlen($token) === 48 ? $this->invitations->find($token) : null;
    }
}
