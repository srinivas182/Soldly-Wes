<?php

namespace App\Http\Controllers;

use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The buyer's private page for their offer, from the link in their email or text: where it stands,
 * its history, and updating, withdrawing or confirming it. No account needed.
 */
class OfferPublicController extends Controller
{
    public function __construct(private readonly Offers $offers) {}

    public function show(string $token, PublicListings $listings): Response
    {
        $offer = $this->find($token);
        $listing = $offer->listing;

        return Inertia::render('offer/show', [
            'token' => $token,
            'offer' => [
                'status' => $offer->status,
                'label' => $offer->statusLabel(),
                'awaiting' => $offer->awaiting,
                'open' => $offer->isOpen(),
                'needs_confirming' => $offer->buyer_confirmed_at === null,
                'address' => $listing?->displayAddress() ?? '',
                'listing_url' => $listing !== null && in_array($listing->status, PublicListings::VISIBLE, true) ? $listings->absoluteUrl($listing) : null,
                'state_notice' => $listing !== null ? config('offers.states.'.strtoupper((string) $listing->state)) : null,
                'current' => OfferTerms::present($offer->current),
                'versions' => array_values($offer->versions->map(fn (OfferVersion $v) => OfferTerms::present($v))->all()),
            ],
            'conditions' => OfferVersion::CONDITIONS,
        ]);
    }

    public function update(Request $request, string $token): RedirectResponse
    {
        $offer = $this->find($token);
        $this->offers->update($offer, OfferTerms::from($request->validate(OfferTerms::rules())));

        return back()->with('status', 'Your updated offer has been sent to the seller.');
    }

    public function withdraw(string $token): RedirectResponse
    {
        $this->offers->withdraw($this->find($token));

        return back()->with('status', 'Your offer has been withdrawn.');
    }

    public function confirm(string $token): RedirectResponse
    {
        $this->offers->confirm($this->find($token));

        return back()->with('status', 'Thanks. Your offer is confirmed.');
    }

    private function find(string $token): Offer
    {
        return Offer::query()->with(['listing', 'current', 'versions', 'conversation', 'contact'])->where('token', $token)->firstOrFail();
    }
}
