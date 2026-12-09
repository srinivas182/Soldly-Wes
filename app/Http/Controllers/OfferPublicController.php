<?php

namespace App\Http\Controllers;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferRound;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\OfferRoom;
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
    public function __construct(private readonly Offers $offers, private readonly OfferRoom $room) {}

    public function show(string $token, PublicListings $listings): Response
    {
        $offer = $this->find($token);
        $listing = $offer->listing;
        $round = $offer->offer_round_id !== null ? OfferRound::query()->find($offer->offer_round_id) : null;
        $round = $round?->isRunning() && $offer->isOpen() ? $round : null;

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
                'counter' => $offer->status === 'countered' && $offer->awaiting === 'buyer',
                'standing' => $this->room->standing($offer)['text'],
                'round' => $round === null ? null : ['deadline' => $round->deadline->toIso8601String(), 'confirmed' => $offer->final_confirmed_at !== null, 'message' => $round->message],
                'backup' => $offer->isOpen() && $offer->deferred_at !== null && $listing?->status === ListingStatus::UnderOffer,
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

    /** The buyer accepts the seller's counter-offer. */
    public function acceptCounter(string $token): RedirectResponse
    {
        $this->room->buyerAccept($this->find($token));

        return back()->with('status', 'You accepted the seller\'s terms. Next, the contract: nothing is binding until it is signed.');
    }

    public function declineCounter(string $token): RedirectResponse
    {
        $this->room->buyerDecline($this->find($token));

        return back()->with('status', 'You declined the seller\'s counter-offer.');
    }

    /** Best and final: the buyer's offer stands as it is. */
    public function confirmFinal(string $token): RedirectResponse
    {
        $this->room->confirmFinal($this->find($token));

        return back()->with('status', 'Thanks. Your offer stands as your best and final.');
    }

    private function find(string $token): Offer
    {
        return Offer::query()->with(['listing', 'current', 'versions', 'conversation', 'contact'])->where('token', $token)->firstOrFail();
    }
}
