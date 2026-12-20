<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\SignIn\GoogleSignIn;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Seller\SellerStart;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign-up. On a storefront it is the seller start: the estimate the person just saw carries
 * straight into the account and becomes their draft listing.
 */
class RegisteredUserController extends Controller
{
    public function __construct(private readonly CurrentStorefront $storefront) {}

    public function create(Request $request, GoogleSignIn $google, Funnel $funnel): Response
    {
        if (! $this->storefront->has()) {
            return Inertia::render('auth/register', ['googleEnabled' => $google->configured()]);
        }

        $estimate = $this->estimate($request->query('estimate'));
        $funnel->record($request, 'signup_started');

        return Inertia::render('storefront/start', [
            'estimate' => $estimate?->load('suburb')->toPublicArray(),
            'googleEnabled' => $google->configured(),
            'consentText' => [
                'collection' => config('consent.collection_notice.text'),
                'marketing' => config('consent.marketing.text'),
            ],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, ConsentRecorder $consents, SellerStart $start, Funnel $funnel): RedirectResponse
    {
        $onStorefront = $this->storefront->has();

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            ...($onStorefront ? [
                'collection_notice' => ['accepted'],
                'marketing' => ['boolean'],
                'estimate' => ['nullable', 'string', 'size:26'],
                'cf-turnstile-response' => [new HumanVerified($request->ip())],
            ] : []),
        ], ['collection_notice.accepted' => 'Please confirm you have read the collection notice.']);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        if ($onStorefront) {
            $consents->record('collection_notice', 'seller_sign_up', $request, $user->id, $user->email);
            if ($request->boolean('marketing')) {
                $consents->record('marketing', 'seller_sign_up', $request, $user->id, $user->email);
            }
            $listing = $start->begin($user, $this->estimate($request->input('estimate')), $this->storefront->get());
            $funnel->record($request, 'signup_done');
        }

        Auth::login($user);

        // Someone who came to buy a package goes back to it (it asks them to confirm their email first) (Sprint 48.28).
        return isset($listing) ? to_route('seller.home') : redirect()->intended(route('dashboard', absolute: false));
    }

    /** An estimate made on this storefront, by its public id. */
    private function estimate(mixed $publicId): ?PriceEstimate
    {
        if (! is_string($publicId) || strlen($publicId) !== 26) {
            return null;
        }

        return PriceEstimate::query()
            ->where('public_id', strtolower($publicId))
            ->where('storefront_id', $this->storefront->id())
            ->first();
    }
}
