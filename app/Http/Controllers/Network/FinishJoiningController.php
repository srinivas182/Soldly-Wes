<?php

namespace App\Http\Controllers\Network;

use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\NetworkMembers;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentAgency;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** An approved agent finishes joining (Sprint 18.1): an account, the agreement, then the monthly fee. */
class FinishJoiningController extends Controller
{
    public function __construct(private readonly NetworkMembers $members) {}

    public static function routes(): void
    {
        Route::get('network/join/{token}', [self::class, 'show'])->name('network.finish');
        Route::post('network/join/{token}/register', [self::class, 'register'])->middleware(['guest', 'throttle:public-forms'])->name('network.finish.register');
        Route::post('network/join/{token}/sign', [self::class, 'sign'])->middleware(['auth', 'throttle:20,1'])->name('network.finish.sign');
        Route::post('network/join/{token}/pay', [self::class, 'pay'])->middleware(['auth', 'throttle:20,1'])->name('network.finish.pay');
        Route::get('network/join/{token}/continue', fn (string $token) => redirect('/network/join/'.$token))->middleware('auth')->name('network.finish.continue');
        Route::get('network/join/{token}/done', [self::class, 'done'])->middleware('auth')->name('network.finish.done');
    }

    public function show(Request $request, string $token): Response
    {
        $member = $this->find($token);
        $network = $this->members->network($member->agency);
        $user = $request->user();

        return Inertia::render('network/finish-joining', [
            'token' => $token,
            'member' => ['name' => $member->name, 'email' => $member->email, 'type' => $member->type->name, 'fee_cents' => $member->type->monthly_fee_cents,
                'trial_days' => $member->type->trial_days, 'signed' => $member->agreement_signed_at !== null, 'status' => $member->status],
            'network' => ['name' => $member->agency->name],
            'agreement' => ['title' => $network->agreement_title, 'body' => $network->agreementText(), 'version' => $network->agreement_version],
            'account' => $user instanceof User ? ['email' => $user->email, 'matches' => Str::lower($user->email) === $member->email] : null,
            'has_account' => User::query()->where('email', $member->email)->exists(),
        ]);
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $member = $this->find($token);
        abort_if(User::query()->where('email', $member->email)->exists(), 409, 'Please sign in to finish joining.');
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', Password::defaults()]]);
        $user = User::query()->create(['name' => $data['name'], 'email' => $member->email, 'password' => Hash::make($data['password'])]);
        $user->forceFill(['email_verified_at' => now()])->save(); // the link was sent to this address
        Auth::login($user);
        $request->session()->regenerate();

        return back()->with('status', 'Your account is ready. Now sign the agreement.');
    }

    public function sign(Request $request, string $token): RedirectResponse
    {
        $member = $this->find($token);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'agree' => ['accepted']], ['agree.accepted' => 'Tick to confirm you agree.']);
        $this->members->sign($member, $this->user($request), $data['name'], (string) $request->ip());
        $member->refresh();
        if ($member->status === 'active') {
            $request->session()->put(SetCurrentAgency::SESSION_KEY, $member->agency_id);

            return redirect('/agent')->with('status', 'Welcome to '.$member->agency->name.'.');
        }

        return back()->with('status', 'Signed. Last step: add a card for your monthly fee.');
    }

    public function pay(Request $request, string $token): HttpResponse
    {
        $member = $this->find($token);
        abort_unless($member->user_id === $this->user($request)->id, 403);
        $url = $this->members->checkoutUrl($member, url("/network/join/{$token}/done?session={CHECKOUT_SESSION_ID}"), url("/network/join/{$token}"));

        return Inertia::location($url);
    }

    public function done(Request $request, string $token): RedirectResponse
    {
        $member = strlen($token) === 48 ? $this->members->findByToken($token) : null;
        if ($member === null) {
            return redirect('/agent'); // already finished (the webhook got there first)
        }
        abort_unless($member->user_id === $this->user($request)->id, 403);
        $this->members->confirmCheckout($member);
        $member->refresh();
        if ($member->status !== 'active') {
            return redirect("/network/join/{$token}")->with('status', 'We\'re waiting for Stripe to confirm your card. This page will be ready in a minute.');
        }
        $request->session()->put(SetCurrentAgency::SESSION_KEY, $member->agency_id);

        return redirect('/agent')->with('status', 'Welcome to '.$member->agency->name.'.');
    }

    private function find(string $token): NetworkMember
    {
        $member = strlen($token) === 48 ? $this->members->findByToken($token) : null;
        abort_if($member === null || $member->status !== 'approved', 404);

        return $member;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
