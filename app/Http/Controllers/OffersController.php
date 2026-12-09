<?php

namespace App\Http\Controllers;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\OfferPlans;
use App\Domain\Offer\Offers;
use App\Domain\Offer\OfferTerms;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Offers for the seller, agent or agency: every listing's offers, offers entered from a call or
 * email, and how each listing takes offers. The full room (Plus, Assisted, Pro, Network) shows the
 * offers themselves; other plans receive them as structured messages in the inbox.
 */
class OffersController extends Controller
{
    public function __construct(
        private readonly InspectionAccess $listings,
        private readonly InboxAccess $inbox,
        private readonly OfferPlans $plans,
        private readonly Offers $offers,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->authUser($request);
        $area = $this->area($request);
        $listings = $this->listings->listings($user, $area, 'offers')->whereIn('status', [ListingStatus::Active, ListingStatus::UnderOffer, ListingStatus::Sold])
            ->with('package')->orderByDesc('id')->limit(50)->get();
        $offers = Offer::query()->visible()->with(['contact', 'current'])->whereIn('listing_id', $listings->pluck('id'))->orderByDesc('id')->get()->groupBy('listing_id');
        $settings = ListingOfferSettings::query()->whereIn('listing_id', $listings->pluck('id'))->get()->keyBy('listing_id');

        return Inertia::render('offers/index', [
            'area' => $area,
            'listings' => array_values($listings->map(function (Listing $l) use ($offers, $settings) {
                $room = $this->plans->hasRoom($l);
                $sealed = Offers::sealedUntil($l);
                $forListing = $offers->get($l->id, collect());
                $s = $settings->get($l->id) ?? new ListingOfferSettings(['listing_id' => $l->id]);

                return [
                    'id' => $l->public_id,
                    'address' => $l->displayAddress(),
                    'status' => $l->status->label(),
                    'room' => $room,
                    'closed' => Offers::closedReason($l),
                    'legal' => app(ComplianceChecklist::class)->summary($l),
                    'sealed_until' => $sealed?->toIso8601String(),
                    'count' => $forListing->count(),
                    'open_count' => $forListing->filter(fn (Offer $o) => $o->isOpen())->count(),
                    'settings' => ['accepting' => $s->accepting, 'pre_auction' => $s->pre_auction, 'closes_at' => $s->closes_at?->toIso8601String(), 'auction' => $l->sale_method?->value === 'auction'],
                    'offers' => $room ? array_values($forListing->map(fn (Offer $o) => [
                        'id' => $o->id,
                        'buyer' => $o->contact?->displayName() ?? 'Buyer',
                        'status' => $o->status,
                        'label' => $o->statusLabel(),
                        'source' => $o->source,
                        'confirmed' => $o->buyer_confirmed_at !== null,
                        'mobile_verified' => $o->mobile_verified_at !== null,
                        'terms' => $sealed !== null ? null : OfferTerms::present($o->current),
                        'at' => $o->created_at->toIso8601String(),
                    ])->all()) : [],
                ];
            })->all()),
            'prefill' => $this->prefill($request, $user, $area),
            'conditions' => OfferVersion::CONDITIONS,
        ]);
    }

    /** An offer the buyer made by phone, email or text, written down for them to confirm. */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->authUser($request);
        $area = $this->area($request);
        $data = $request->validate([
            'listing' => ['required', 'string'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32'],
            ...OfferTerms::rules(),
        ], ['email.required_without' => 'Enter the buyer\'s email or mobile so they can confirm the offer.']);
        $listing = $this->listings->listings($user, $area, 'offers')->where('public_id', (string) $data['listing'])->firstOrFail();
        $this->offers->submit($listing, OfferTerms::from($data), ['name' => (string) $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null], 'entered', $user);

        return back()->with('status', 'Offer recorded. We have asked the buyer to confirm it.');
    }

    /** How a listing takes offers. */
    public function settings(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listings->listings($this->authUser($request), $this->area($request), 'offers')->where('public_id', $listing)->firstOrFail();
        $data = $request->validate([
            'accepting' => ['required', 'boolean'],
            'pre_auction' => ['required', 'boolean'],
            'closes_at' => ['nullable', 'date'],
        ]);
        $settings = ListingOfferSettings::for($model->id);
        $settings->fill([
            'accepting' => (bool) $data['accepting'],
            'pre_auction' => (bool) $data['pre_auction'],
            'closes_at' => isset($data['closes_at']) && $data['closes_at'] !== '' ? Carbon::parse((string) $data['closes_at'], 'Australia/Sydney')->utc() : null,
        ])->save();

        return back()->with('status', 'Offer settings saved.');
    }

    /**
     * Turning an inbox conversation into an offer: the buyer and listing are filled in.
     *
     * @return array{listing: string, name: string, email: string, phone: string}|null
     */
    private function prefill(Request $request, User $user, string $area): ?array
    {
        $id = $request->query('conversation');
        if (! is_numeric($id)) {
            return null;
        }
        $conversation = $this->inbox->query($user, $area)->with(['contact', 'listing'])->find((int) $id);
        $contact = $conversation?->contact;
        if ($conversation === null || ! $contact instanceof Contact || $conversation->listing === null) {
            return null;
        }

        return [
            'listing' => $conversation->listing->public_id,
            'name' => (string) $contact->name,
            'email' => (string) $contact->email,
            'phone' => (string) (Phone::display($contact->mobile) ?? ''),
        ];
    }

    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, ['seller', 'agent', 'agency'], true), 404);

        return $area;
    }
}
