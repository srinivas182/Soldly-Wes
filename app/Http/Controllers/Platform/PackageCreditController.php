<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Payments;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Seller\Credits\PackageCredit;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Seller\PrivateSelling;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use App\Support\Leave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Packages bought for a named property (Sprint 30.3): buy one for an address, list with it, or
 * give it to any agent; agents accept or decline packages given to them, or buy one upfront.
 */
class PackageCreditController extends Controller
{
    public function __construct(private readonly PackageCredits $credits) {}

    public static function routes(): void
    {
        Route::get('packages', [self::class, 'index'])->name('packages.index');
        Route::get('packages/buy', [self::class, 'create'])->name('packages.buy');
        Route::post('packages/buy', [self::class, 'store'])->middleware('throttle:checkout')->name('packages.store');
        Route::get('packages/{credit}/agents', [self::class, 'agents'])->middleware('throttle:60,1')->name('packages.agents');
        Route::post('packages/{credit}/use', [self::class, 'use'])->name('packages.use');
        Route::post('packages/{credit}/give', [self::class, 'give'])->name('packages.give');
        Route::post('packages/{credit}/take-back', [self::class, 'takeBack'])->name('packages.take-back');
        Route::post('packages/{credit}/accept', [self::class, 'accept'])->name('packages.accept');
        Route::post('packages/{credit}/decline', [self::class, 'decline'])->name('packages.decline');
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        ['mine' => $mine, 'offered' => $offered] = $this->credits->forUser($user);

        return Inertia::render('platform/packages', [
            'mine' => $mine->map(fn (PackageCredit $c) => $this->row($c))->values(),
            'offered' => $offered->map(fn (PackageCredit $c) => [
                ...$this->row($c),
                'seller' => (string) $c->buyer->name,
                'agency' => $c->offeredAgency?->name,
                'answer_by' => $c->offer_expires_at?->toIso8601String(),
            ])->values(),
            'bought' => $request->query('bought') !== null,
            'canBuy' => $this->credits->catalog()->isNotEmpty(),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if (! app(PrivateSelling::class)->open()) {
            return $this->closed();
        }
        $user = $this->user($request);
        $chosen = (string) $request->query('package', '');
        $catalog = $this->credits->catalog();
        // Landlords see the landlord packages, sellers the sale ones (Sprint 30.8).
        $rent = $request->query('for') === 'rent' || $catalog->firstWhere('slug', $chosen)?->forRental() === true;

        return Inertia::render('platform/package-buy', [
            'packages' => $catalog->filter(fn (SellerPackage $p) => $p->forRental() === $rent)->map(fn (SellerPackage $p) => $p->toPublicArray())->values(),
            'chosen' => $chosen,
            'rent' => $rent,
            'everyPackage' => $rent ? [] : FeatureCatalogue::everyPackage(), // Sprint 47.0
            // An agent can buy for their agency, to launch a listing (Sprint 30.3); landlord packages are for landlords.
            'agencies' => $rent ? [] : $this->agentAgencies($user)->map(fn (Agency $a) => ['id' => $a->id, 'name' => $a->name])->values(),
            'cancelled' => $request->query('checkout') === 'cancelled',
        ]);
    }

    public function store(Request $request, Payments $payments): HttpResponse
    {
        if (! app(PrivateSelling::class)->open()) {
            return $this->closed();
        }
        $user = $this->user($request);
        $data = $request->validate([
            'package' => ['required', 'string', 'max:40'],
            'street_address' => ['required', 'string', 'max:160'],
            'place' => ['required', 'string', 'max:80'],
            'agency' => ['nullable', 'integer'],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ], ['place.required' => 'Enter the suburb.']);

        $agency = isset($data['agency']) ? $this->agentAgencies($user)->firstWhere('id', (int) $data['agency']) : null;
        if (isset($data['agency']) && $agency === null) {
            return back()->withErrors(['agency' => 'Choose one of your agencies.'])->withInput();
        }

        $order = $this->credits->buy($user, (string) $data['package'], [
            'street_address' => (string) $data['street_address'],
            'place' => (string) $data['place'],
        ], isset($data['promo_code']) ? (string) $data['promo_code'] : null, $agency);

        $done = url('/packages?bought=1');
        $url = $payments->checkout($order, $done, url('/packages/buy?package='.urlencode((string) $data['package']).'&checkout=cancelled'));

        return $url === $done ? redirect($done) : Leave::to($url);
    }

    /** Directory agents to give a package to, by name or the property's suburb. */
    public function agents(Request $request, PackageCredit $credit, AgentDirectory $directory): JsonResponse
    {
        abort_unless($credit->buyer_id === $this->user($request)->id, 404);
        $name = trim((string) $request->query('name', ''));

        return response()->json([
            'data' => array_slice($directory->search($name === '' ? $credit->suburb_name.' '.$credit->postcode : null, $name === '' ? null : $name), 0, 12),
        ]);
    }

    public function use(Request $request, PackageCredit $credit): RedirectResponse
    {
        $listing = $this->credits->use($credit, $this->user($request));

        return redirect($listing->agency_id === null ? "/seller/listings/{$listing->public_id}/edit" : "/agent/listings/{$listing->public_id}/edit")
            ->with('status', 'package-used');
    }

    public function give(Request $request, PackageCredit $credit, AgentDirectory $directory): RedirectResponse
    {
        $data = $request->validate(['agent' => ['required', 'integer']]);
        $profile = $directory->find((int) $data['agent']);
        if ($profile === null) {
            return back()->withErrors(['agent' => 'That agent is not available. Please pick another.']);
        }
        $this->credits->give($credit, $this->user($request), $profile->loadMissing('user'));

        return back()->with('status', 'package-given');
    }

    public function takeBack(Request $request, PackageCredit $credit): RedirectResponse
    {
        $this->credits->takeBack($credit, $this->user($request));

        return back()->with('status', 'package-taken-back');
    }

    public function accept(Request $request, PackageCredit $credit): RedirectResponse
    {
        $listing = $this->credits->accept($credit, $this->user($request));

        return redirect("/agent/listings/{$listing->public_id}/edit")->with('status', 'package-accepted');
    }

    public function decline(Request $request, PackageCredit $credit): RedirectResponse
    {
        $this->credits->decline($credit, $this->user($request));

        return back()->with('status', 'package-declined');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PackageCredit $c): array
    {
        return [
            'id' => $c->public_id,
            'address' => $c->address(),
            'suburb' => $c->suburb_name,
            'package' => $c->package->name,
            'price_cents' => $c->price_cents,
            // What was actually paid, GST and any promo code included (Wes demo guide, 20 Dec 2026).
            'paid_cents' => $c->order?->total_cents,
            'includes_sre' => $c->includes_sre,
            'status' => $c->status,
            'agent_bought' => $c->boughtByAgent(),
            'rental' => $c->package->forRental(),
            'offered_to' => $c->offeredUser?->name,
            'offered_agency' => $c->offeredAgency?->name,
            'answer_by' => $c->offer_expires_at?->toIso8601String(),
            'expires_at' => $c->expires_at?->toIso8601String(),
            'listing_url' => $c->listing !== null ? ($c->listing->agency_id === null ? "/seller/listings/{$c->listing->public_id}/edit" : null) : null,
        ];
    }

    /**
     * Agencies the person lists for.
     *
     * @return Collection<int, Agency>
     */
    private function agentAgencies(User $user): Collection
    {
        return $user->agencies()
            ->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])
            ->get(['agencies.id', 'agencies.name', 'agencies.legal_name', 'agencies.abn'])
            ->toBase();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Sprint 52.1: Soldly sells to agencies only, so no new packages are bought here. Credits already bought still work. */
    private function closed(): RedirectResponse
    {
        return redirect('/sell')->with('status', Brand::name().' now works with agencies only. Ask a local agency to sell your home privately.');
    }
}
