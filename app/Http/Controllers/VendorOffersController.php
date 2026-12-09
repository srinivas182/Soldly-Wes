<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\Notifications\VendorMessage;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\OfferTerms;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Sales;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vendor of an agency listing, from their secure link: every offer as it arrives (Victoria
 * requires all offers to be passed on), and either answering them or telling the agent what to do,
 * as the agency set.
 */
class VendorOffersController extends Controller
{
    public function __construct(private readonly OfferRoom $room, private readonly AuditLogger $audit) {}

    public function show(string $token): Response
    {
        [$settings, $listing] = $this->find($token);
        $sealed = OfferRoom::sealed($listing);
        $rules = $settings->vendor_instructions ?? [];
        $offers = Offer::query()->visible()->with(['contact', 'current'])->where('listing_id', $listing->id)->orderBy('id')->get()
            ->filter(fn (Offer $o) => ! (isset($rules['below_cents']) && ($o->current->price_cents ?? 0) < (int) $rules['below_cents']));
        $this->audit->log('offers.vendor_viewed', $listing, [], ['offers' => $offers->count()]);

        $sale = app(Sales::class)->current($listing);

        return Inertia::render('offer/vendor', [
            'sale' => $sale === null ? null : [
                'status' => Sale::STATUSES[$sale->status] ?? $sale->status,
                'steps' => ConveyancerWorkspaceController::milestones($sale->milestones()->get(), Sales::steps($sale)),
            ],
            'token' => $token,
            'address' => $listing->displayAddress(),
            'responds' => $settings->vendor_mode === 'vendor_responds',
            'sealed_until' => $sealed?->toIso8601String(),
            'summary' => $sealed !== null ? null : OfferRoomController::summary($offers->filter(fn (Offer $o) => $o->isOpen())),
            'instructions' => $rules === [] ? null : array_filter([
                ($rules['not_pre_auction'] ?? false) ? 'You asked not to be told about offers before the auction.' : null,
                isset($rules['below_cents']) ? 'You asked not to be told about offers below $'.number_format(intdiv((int) $rules['below_cents'], 100)).'.' : null,
            ]),
            'offers' => array_values($offers->map(fn (Offer $o) => [
                'id' => $o->id,
                'buyer' => $o->contact?->name !== null ? explode(' ', (string) $o->contact->name)[0] : 'Buyer',
                'label' => $o->statusLabel(),
                'awaiting_seller' => $o->status === 'submitted' && $o->awaiting === 'seller',
                'terms' => $sealed !== null ? null : OfferTerms::present($o->current),
                'at' => $o->created_at->toIso8601String(),
            ])->all()),
            'conditions' => OfferVersion::CONDITIONS,
        ]);
    }

    public function respond(Request $request, string $token, int $offer): RedirectResponse
    {
        [$settings, $listing] = $this->find($token);
        abort_unless($settings->vendor_mode === 'vendor_responds', 403);
        $model = Offer::query()->visible()->with(['listing', 'current', 'contact', 'conversation'])->where('listing_id', $listing->id)->findOrFail($offer);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline', 'counter'])], 'reason' => ['nullable', 'string', 'max:500'], ...array_map(fn ($rules) => ['sometimes', ...(array) $rules], OfferTerms::rules())]);
        $status = match ($data['action']) {
            'accept' => $this->accept($model),
            'decline' => $this->room->decline($model, 'vendor', null, $data['reason'] ?? null) ?? 'Offer declined. The buyer has been told.',
            default => $this->counter($model, $data),
        };
        $this->tellAgents($listing, 'The vendor '.($data['action'] === 'counter' ? 'countered' : $data['action'].'ed').' the offer from '.($model->contact?->displayName() ?? 'a buyer').'.');

        return back()->with('status', $status);
    }

    /** The vendor tells their agent what they want to do. */
    public function message(Request $request, string $token): RedirectResponse
    {
        [, $listing] = $this->find($token);
        $text = (string) $request->validate(['message' => ['required', 'string', 'max:2000']])['message'];
        $this->tellAgents($listing, $text);
        $this->audit->log('offers.vendor_message', $listing, [], ['length' => mb_strlen($text)]);

        return back()->with('status', 'Sent to your agent.');
    }

    private function accept(Offer $offer): string
    {
        $this->room->accept($offer, 'vendor', null);

        return 'Offer accepted, subject to contract. Your agent will arrange the contract.';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function counter(Offer $offer, array $data): string
    {
        $this->room->counter($offer, OfferTerms::from($data), 'vendor', null);

        return 'Counter-offer sent to the buyer.';
    }

    private function tellAgents(Listing $listing, string $text): void
    {
        $users = $listing->lead_agent_id !== null ? User::query()->whereKey($listing->lead_agent_id)->get() : collect();
        if ($users->isEmpty() && $listing->agency_id !== null) {
            $users = Agency::query()->find($listing->agency_id)?->principals()->values() ?? collect();
        }
        if ($users->isNotEmpty()) {
            Notification::send($users, new VendorMessage($listing->displayAddress(), $text, url('/'.($listing->lead_agent_id !== null ? 'agent' : 'agency').'/offers/'.$listing->public_id)));
        }
    }

    /**
     * @return array{0: ListingOfferSettings, 1: Listing}
     */
    private function find(string $token): array
    {
        $settings = ListingOfferSettings::query()->where('vendor_token', $token)->firstOrFail();
        $listing = Listing::acrossAgencies()->findOrFail($settings->listing_id);
        abort_if($listing->agency_id === null, 404);

        return [$settings, $listing];
    }
}
