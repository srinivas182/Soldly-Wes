<?php

namespace App\Http\Controllers;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferRound;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Sales;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\FinanceProofs;
use App\Domain\Verification\Models\FinanceProof;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The buyer's private page for their offer, from the link in their email or text: where it stands,
 * its history, and updating, withdrawing or confirming it. No account needed.
 */
class OfferPublicController extends Controller
{
    public function __construct(private readonly Offers $offers, private readonly OfferRoom $room, private readonly BuyerIdentity $identity) {}

    public function show(string $token, PublicListings $listings): Response
    {
        $offer = $this->find($token);
        $listing = $offer->listing;
        $round = $offer->offer_round_id !== null ? OfferRound::query()->find($offer->offer_round_id) : null;
        $round = $round?->isRunning() && $offer->isOpen() ? $round : null;

        $disclosure = DisclosureLink::query()->where('listing_id', $offer->listing_id)->where('contact_id', $offer->contact_id)->whereNull('revoked_at')->latest('id')->first();

        return Inertia::render('offer/show', [
            'token' => $token,
            'documents_url' => $disclosure?->usable() ? $disclosure->url() : null,
            'sale' => ($sale = Sale::query()->where('offer_id', $offer->id)->latest('id')->first()) === null ? null : [
                'status' => Sale::STATUSES[$sale->status] ?? $sale->status,
                'steps' => ConveyancerWorkspaceController::milestones($sale->milestones()->get(), Sales::steps($sale)),
            ],
            'offer' => [
                'status' => $offer->status,
                'label' => $offer->held_for_id_at !== null && $offer->isOpen() ? Offer::HELD_LABEL : $offer->statusLabel(),
                'held' => $offer->held_for_id_at !== null && $offer->isOpen(),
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
            'identity' => $this->identity->options($offer),
            'id_required' => ($settings = ListingOfferSettings::for($offer->listing_id))->require_id_to_offer ? 'offer' : ($settings->require_id ? 'accept' : null),
            'finance' => array_values(FinanceProof::query()->where('offer_id', $offer->id)->latest('id')->get()->map(fn (FinanceProof $p) => [
                'id' => $p->id,
                'kind' => $p->kind,
                'status' => $p->status,
                'badge' => $p->badge($offer->current?->price_cents),
                'name_matches' => $p->name_matches,
                'file' => $p->path !== null,
            ])->all()),
        ]);
    }

    /** Verify with the buyer's bank (ConnectID): off to the bank, and back to the callback. */
    public function verifyBank(Request $request, string $token): SymfonyResponse
    {
        $offer = $this->find($token);
        $bank = (string) $request->validate(['bank' => ['required', 'string', 'max:190']])['bank'];

        return Inertia::location($this->identity->startBank($offer, $bank));
    }

    /** Verify with a driver licence or passport on the provider's page. */
    public function verifyDocument(string $token): SymfonyResponse
    {
        return Inertia::location($this->identity->startDocument($this->find($token)));
    }

    /** A pre-approval letter or proof of funds, read for the seller's badge. */
    public function finance(Request $request, string $token, FinanceProofs $proofs): RedirectResponse
    {
        $offer = $this->find($token);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'kind' => ['required', 'in:preapproval,funds'],
            'share_amount' => ['boolean'],
        ]);
        /** @var UploadedFile $file */
        $file = $data['file'];
        $proofs->upload($offer, $file, (string) $data['kind'], (bool) ($data['share_amount'] ?? false));

        return back()->with('status', 'Thanks. We are reading it now; the seller sees only the badge, never the document.');
    }

    public function deleteFinance(string $token, int $proof, FinanceProofs $proofs): RedirectResponse
    {
        $offer = $this->find($token);
        $proofs->delete(FinanceProof::query()->where('offer_id', $offer->id)->findOrFail($proof));

        return back()->with('status', 'Deleted.');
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
