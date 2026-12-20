<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\AccountEmails;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        $user = $this->authUser($request);

        // A clear message either way (QA round 4): shown as a toast on the page they land on.
        $message = $user->hasVerifiedEmail() ? 'Your email was already confirmed.' : 'Thanks, your email is confirmed.';
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        // Carry on where they were going, such as buying a package (Sprint 48.28).
        $next = AccountEmails::nextPath($request->query('next'));
        if ($next !== null) {
            $request->session()->forget('url.intended');

            return redirect($next)->with('status', $message);
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1')->with('status', $message);
    }
}
