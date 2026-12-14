<?php

namespace App\Http\Controllers\Partners;

use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * soldsolo.com.au/partners (Sprint 40.4): the referral programme for anyone, especially
 * socialrealestate.ai members, and joining it. Agencies and agents are partners already.
 */
class PublicPartnersController extends Controller
{
    public function show(Request $request, PartnerSettings $settings): Response
    {
        $c = $settings->all();
        $user = $request->user();

        return Inertia::render('platform/partners', [
            'enabled' => $c['enabled'],
            'rate' => $c['rates']['partner'],
            'agencyRate' => $c['rates']['agency'],
            'agentRate' => $c['rates']['agent'],
            'termMonths' => $c['term_months'],
            'holdDays' => $c['hold_days'],
            'minPayoutCents' => $c['min_payout_cents'],
            'signedIn' => $user instanceof User,
        ]);
    }

    public function signUp(Request $request, Partners $partners): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ], ['terms.accepted' => 'Please accept the partner terms to join.']);
        $user = User::query()->create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
        event(new Registered($user));
        Auth::login($user);
        $partners->forOutsider($user);

        return redirect('/partner')->with('status', 'Welcome. Here is your link.');
    }

    /** Someone already signed in joins as an outside partner. */
    public function join(Request $request, Partners $partners): RedirectResponse
    {
        $request->validate(['terms' => ['accepted']], ['terms.accepted' => 'Please accept the partner terms to join.']);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $partners->forOutsider($user);

        return redirect('/partner');
    }
}
