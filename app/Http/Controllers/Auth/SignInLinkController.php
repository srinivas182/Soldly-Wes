<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\SignIn\EmailSignInLink;
use App\Domain\Identity\SignIn\LoginTokens;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Passwordless sign-in: "Email me a sign-in link", and the single-use link itself (also used to
 * finish Google sign-in on the site the person started from).
 */
class SignInLinkController extends Controller
{
    public function send(Request $request, LoginTokens $tokens, CurrentStorefront $storefront): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ]);

        $user = User::query()->where('email', mb_strtolower((string) $data['email']))->first();

        if ($user !== null) {
            $token = $tokens->issue($user, LoginTokens::EMAIL_LINK);
            $user->notify(new EmailSignInLink(
                url: $request->getSchemeAndHttpHost().'/login/token/'.$token,
                siteName: $storefront->get()->name ?? (string) config('app.name'),
            ));
        }

        // The same answer either way, so nobody can find out which emails have accounts.
        return back()->with('status', 'If that email has an account, we have sent a sign-in link. It works for 15 minutes.');
    }

    public function consume(Request $request, string $token, LoginTokens $tokens): RedirectResponse
    {
        $record = $tokens->consume($token);

        if ($record === null) {
            return to_route('login')->with('status', 'That sign-in link has expired or was already used. Ask for a new one.');
        }

        $user = $record->user;

        // Opening the link proves the person controls the email address.
        if ($record->purpose === LoginTokens::EMAIL_LINK && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        // Two-step login still applies.
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(LoginRequest::SESSION_USER, $user->id);
            $request->session()->put(LoginRequest::SESSION_REMEMBER, false);

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        $to = $record->redirect_to;

        return is_string($to) && str_starts_with($to, '/') && ! str_starts_with($to, '//')
            ? redirect($to)
            : redirect()->intended(route('dashboard', absolute: false));
    }
}
