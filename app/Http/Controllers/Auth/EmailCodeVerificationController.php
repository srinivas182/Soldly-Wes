<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\EmailCodes\EmailCode;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Confirm your email" with a six-digit code instead of waiting for the link (Sprint 53.2, owner test 1g): for
 * accounts made before the sign-up code, or whose link went missing. On the test site 123456 also works.
 */
class EmailCodeVerificationController extends Controller
{
    public function send(Request $request, EmailCode $codes): RedirectResponse
    {
        $user = $this->authUser($request);
        if (! $user->hasVerifiedEmail()) {
            $codes->send($user->email, 'verify', $user->name);
        }

        return back()->with('status', 'verification-code-sent');
    }

    public function verify(Request $request, EmailCode $codes): RedirectResponse
    {
        $user = $this->authUser($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Enter the 6-digit code.']);
        if (! $user->hasVerifiedEmail()) {
            if (! $codes->check($user->email, $data['code'], 'verify')) {
                return back()->withErrors(['code' => 'That code isn’t right or has expired. Send a new code and try again.']);
            }
            if ($user->markEmailAsVerified()) {
                event(new Verified($user));
            }
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1')->with('status', 'Thanks, your email is confirmed.');
    }
}
