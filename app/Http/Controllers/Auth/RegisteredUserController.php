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
        $buyer = $estimate === null && self::buyerSignUp($request);

        return Inertia::render('storefront/start', [
            'estimate' => $estimate?->load('suburb')->toPublicArray(),
            'googleEnabled' => $google->configured(),
            'audience' => $buyer ? 'buyer' : 'seller',
            'consentText' => [
                'collection' => config('consent.collection_notice.text'),
                'marketing' => config($buyer ? 'consent.buyer_marketing.text' : 'consent.marketing.text'),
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
                'audience' => ['nullable', 'in:buyer,seller'],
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
            $buyer = $request->input('audience') === 'buyer';
            $source = $buyer ? 'buyer_sign_up' : 'seller_sign_up';
            // Sprint 70.7: a seller who has not listed yet still lands on My sale.
            $user->forceFill(['signed_up_as' => $buyer ? 'buyer' : 'seller'])->save();
            $consents->record('collection_notice', $source, $request, $user->id, $user->email);
            if ($request->boolean('marketing')) {
                // The wording the person agreed to is recorded with it, so a buyer's consent is kept as the buyer's.
                $consents->record($buyer ? 'buyer_marketing' : 'marketing', $source, $request, $user->id, $user->email);
            }
            $listing = $start->begin($user, $this->estimate($request->input('estimate')), $this->storefront->get());
            $funnel->record($request, 'signup_done');
        }

        // Sprint 70.10 (retest 30 Dec 2026): someone who chose a package on Pricing signs up on the main site, not on
        // Soldly Homes. They came to sell, so they land on My sale too.
        if (! $onStorefront && str_contains((string) $request->session()->get('url.intended', ''), '/packages/buy')) {
            $user->forceFill(['signed_up_as' => 'seller'])->save();
        }

        Auth::login($user);

        // Someone who came to buy a package goes back to it (it asks them to confirm their email first) (Sprint 48.28).
        return isset($listing) ? to_route('seller.home') : redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * A buyer signing up (story test, 29 Dec 2026): they came from saving a home or booking on a listing, or asked for
     * it with ?for=buyer. They see buyer wording, not "Start your free listing".
     */
    public static function buyerSignUp(Request $request): bool
    {
        if ($request->query('for') === 'buyer') {
            return true;
        }
        $intended = (string) $request->session()->get('url.intended', '');

        return str_contains($intended, '/property/') || str_contains($intended, '/buyer') || str_contains($intended, '/saved-homes/');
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
