<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Geo\Address\AddressLookup;
use App\Domain\Leads\AppraisalQr\AppraisalQrs;
use App\Domain\Marketing\Analytics\Funnel;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Seller\SellerStart;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Valuation\EstimateService;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\PropertyQuery;
use App\Domain\Valuation\PropertyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreEstimateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Free price estimate on a storefront: the form, the result page and corrections.
 */
class EstimateController extends Controller
{
    public function create(Request $request, Seo $seo, Funnel $funnel): Response
    {
        $seo->set([
            'title' => 'Free price estimate',
            'description' => 'What could your home sell for? Get a free, instant price estimate with its source and confidence. No email or card needed.',
            'indexable' => true,
            'canonical' => '/estimate',
        ]);
        $funnel->record($request, 'estimate_started');

        $address = $request->query('address');
        $site = app(CurrentStorefront::class)->get();
        $qr = $site?->agency_id !== null ? app(AppraisalQrs::class)->fromVisit($request, $site->agency_id) : null; // Sprint 45.1

        return Inertia::render('storefront/estimate', [
            'appraiser' => $qr?->user?->name,
            'initialAddress' => is_string($address) ? mb_substr(trim($address), 0, 120) : '',
            'propertyTypes' => array_map(fn (PropertyType $t) => ['value' => $t->value, 'label' => $t->label()], PropertyType::cases()),
        ]);
    }

    public function store(StoreEstimateRequest $request, AddressLookup $lookup, EstimateService $service, CurrentStorefront $storefront, Funnel $funnel): RedirectResponse
    {
        $address = $lookup->find((string) $request->validated('address_ref'));

        if ($address === null) {
            throw ValidationException::withMessages(['address_ref' => "We couldn't find that address. Start typing and choose it from the list."]);
        }

        $estimate = $service->estimate(new PropertyQuery(
            address: $address,
            type: PropertyType::from((string) $request->validated('property_type')),
            bedrooms: $this->int($request->validated('bedrooms')),
            bathrooms: $this->int($request->validated('bathrooms')),
            carSpaces: $this->int($request->validated('car_spaces')),
        ), $storefront->id(), $this->userId($request));

        $funnel->record($request, 'estimate_shown');

        return redirect()->route('estimate.show', $estimate);
    }

    public function show(Request $request, PriceEstimate $estimate, CurrentStorefront $storefront, DemandCounter $buyers): Response
    {
        abort_unless($estimate->storefront_id === $storefront->id(), 404);

        $suburb = $estimate->suburb;

        return Inertia::render('storefront/estimate-result', [
            'estimate' => $estimate->load('suburb')->toPublicArray(),
            'propertyTypes' => array_map(fn (PropertyType $t) => ['value' => $t->value, 'label' => $t->label()], PropertyType::cases()),
            'addressRef' => $estimate->address_ref,
            // Signed in already: start the listing straight from the estimate (Sprint 26.1).
            'startUrl' => $request->user() !== null ? '/estimate/'.$estimate->public_id.'/start' : '/register?estimate='.$estimate->public_id,
            'buyers' => $suburb !== null
                ? $buyers->forDisplay($suburb, $estimate->property_type, $estimate->bedrooms, $estimate->mid)
                : null,
            'alertsUrl' => '/buyer-alerts'.($suburb !== null ? '?suburb='.$suburb->id : ''),
            // Sprint 10: a price review from a local agent, for an estimate the person owns.
            // An agency's own storefront: ask the agency for an appraisal (Sprint 11.1).
            'appraisalAgency' => ($sf = $storefront->get()) !== null && ! $sf->is_house && $sf->agency !== null ? $sf->agency->name : null,
            'reviewUrl' => $estimate->user_id !== null && $estimate->user_id === $this->userId($request) && $suburb !== null
                ? '/get-help?task=price_review&estimate='.$estimate->public_id : null,
        ]);
    }

    private function userId(Request $request): ?int
    {
        $user = $request->user();

        return $user instanceof User ? $user->id : null;
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * A signed-in person starts their draft listing from this estimate (Sprint 26.1). Sign-up does
     * this for new people; before, someone already signed in had no way to start one.
     */
    public function start(Request $request, PriceEstimate $estimate, CurrentStorefront $storefront, SellerStart $start): RedirectResponse
    {
        abort_unless($estimate->storefront_id === $storefront->id(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $listing = $start->begin($user, $estimate, $storefront->get());

        return $listing !== null ? redirect('/seller/listings/'.$listing->public_id.'/edit') : redirect('/seller')->with('status', 'Your listing is ready to finish.');
    }
}
