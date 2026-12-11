<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\SignIn\EmailSignInLink;
use App\Domain\Identity\SignIn\LoginToken;
use App\Domain\Identity\SignIn\LoginTokens;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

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
            $code = LoginTokens::newCode();
            $token = $tokens->issue($user, LoginTokens::EMAIL_LINK, $this->safeRedirect($request->input('redirect')), $code);
            $user->notify(new EmailSignInLink(
                url: $request->getSchemeAndHttpHost().'/login/token/'.$token,
                siteName: $storefront->get()->name ?? (string) config('app.name'),
                code: $code,
            ));
        }

        // The same answer either way, so nobody can find out which emails have accounts.
        return back()->with('status', 'If that email has an account, we have sent a sign-in link and a 6-digit code. They work for 15 minutes.');
    }

    /** Signs in with the six-digit code from the email, for when the link opens on another device. */
    public function code(Request $request, LoginTokens $tokens): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'code' => ['required', 'string', 'max:10'],
        ]);

        $record = $tokens->consumeCode((string) $data['email'], (string) $data['code']);
        if ($record === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new email.']);
        }

        return $this->signIn($request, $record);
    }

    public function consume(Request $request, string $token, LoginTokens $tokens): RedirectResponse
    {
        $record = $tokens->consume($token);

        if ($record === null) {
            return to_route('login')->with('status', 'That sign-in link has expired or was already used. Ask for a new one.');
        }

        return $this->signIn($request, $record);
    }

    private function signIn(Request $request, LoginToken $record): RedirectResponse
    {
        $user = $record->user;

        // Opening the link (or entering its code) proves the person controls the email address.
        if ($record->purpose === LoginTokens::EMAIL_LINK && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        // Two-step login still applies.
        if (TestTwoFactorCode::required($user)) {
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

    private function safeRedirect(mixed $to): ?string
    {
        return is_string($to) && str_starts_with($to, '/') && ! str_starts_with($to, '//') && strlen($to) <= 255 ? $to : null;
    }
}
