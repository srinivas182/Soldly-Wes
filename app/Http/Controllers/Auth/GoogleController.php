<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\SignIn\GoogleSignIn;
use App\Domain\Identity\SignIn\LoginTokens;
use App\Domain\Seller\SellerStart;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\StorefrontResolver;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * "Continue with Google": starts on any site, finishes on the platform domain's callback, then
 * hands the person back to the site they started on with a two-minute single-use token.
 */
class GoogleController extends Controller
{
    public function redirect(Request $request, GoogleSignIn $google): RedirectResponse
    {
        abort_unless($google->configured(), 404);

        $estimate = $request->query('estimate');

        return redirect()->away($google->redirectUrl([
            'return_to' => $request->getSchemeAndHttpHost(),
            'estimate' => is_string($estimate) && strlen($estimate) === 26 ? strtolower($estimate) : null,
            'marketing' => $request->boolean('marketing'),
        ]));
    }

    public function callback(
        Request $request,
        GoogleSignIn $google,
        LoginTokens $tokens,
        ConsentRecorder $consents,
        SellerStart $start,
        StorefrontResolver $resolver,
    ): RedirectResponse {
        $context = $google->pullState((string) $request->query('state', ''));
        abort_if($context === null, 419, 'This sign-in has expired. Please try again.');

        $returnTo = $context['return_to'];
        $code = $request->query('code');
        $account = is_string($code) ? $google->user($code) : null;

        if ($account === null) {
            return redirect()->away($returnTo.'/login')->with('status', 'Google sign-in did not complete. Please try again.');
        }

        $host = (string) parse_url($returnTo, PHP_URL_HOST);
        $site = $host !== '' ? $resolver->resolve($host) : null;
        $storefront = $site instanceof Storefront ? $site : null;

        $user = User::query()->where('google_id', $account['sub'])->first()
            ?? User::query()->where('email', $account['email'])->first();
        $isNew = $user === null;

        if ($user === null) {
            $user = User::query()->create([
                'name' => $account['name'],
                'email' => $account['email'],
                'password' => Hash::make(Str::password(32)),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            event(new Registered($user));
        }

        if ($user->google_id === null) {
            $user->forceFill(['google_id' => $account['sub']])->save();
        }

        $redirect = null;
        if ($storefront !== null) {
            if ($isNew) {
                $consents->record('collection_notice', 'google_sign_up', $request, $user->id, $user->email);
                if ($context['marketing']) {
                    $consents->record('marketing', 'google_sign_up', $request, $user->id, $user->email);
                }
            }

            $estimate = $context['estimate'] !== null
                ? PriceEstimate::query()->where('public_id', $context['estimate'])->where('storefront_id', $storefront->id)->first()
                : null;
            if ($start->begin($user, $estimate, $storefront) !== null) {
                $redirect = '/seller';
            }
        }

        $token = $tokens->issue($user, LoginTokens::HANDOFF, $redirect);

        return redirect()->away($returnTo.'/login/token/'.$token);
    }
}
