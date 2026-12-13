<?php

namespace App\Http\Controllers;

use App\Domain\Inspection\InspectionAccess;
use App\Domain\Inspection\Models\InspectionAttendance;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferResponse;
use App\Domain\Offer\Models\OfferRound;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Offer\OfferPlans;
use App\Domain\Offer\OfferRegister;
use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\OfferTerms;
use App\Domain\Sale\NetProceeds;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Trust\TrustSignals;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\FinanceProofs;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The offers room for one listing: compare every offer, answer each one, run best and final, choose
 * what buyers may see, give the vendor access, and download the register. For Plus and Assisted
 * sellers and Pro and Network agencies.
 */
class OfferRoomController extends Controller
{
    public function __construct(
        private readonly InspectionAccess $listings,
        private readonly OfferPlans $plans,
        private readonly OfferRoom $room,
    ) {}

    public function show(Request $request, string $listing): Response|RedirectResponse
    {
        $area = $this->area($request);
        $model = $this->listing($request, $listing);
        if (! $this->plans->hasRoom($model)) {
            return redirect("/{$area}/offers")->with('status', 'The offers room comes with the Plus package and the Pro plan.');
        }
        $sealed = OfferRoom::sealed($model);
        $offers = Offer::query()->visible()->with(['contact', 'current', 'versions', 'responses.user'])->where('listing_id', $model->id)->orderBy('id')->get();
        $visits = InspectionAttendance::query()->where('listing_id', $model->id)->selectRaw('contact_id, count(*) as visits')->groupBy('contact_id')->pluck('visits', 'contact_id');
        $settings = ListingOfferSettings::for($model->id)->load('vendor');
        $round = OfferRound::query()->where('listing_id', $model->id)->latest('id')->first();
        $netInputs = app(NetProceeds::class)->inputs($model);

        return Inertia::render('offers/room', [
            'area' => $area,
            'listing' => [
                'id' => $model->public_id,
                'address' => $model->displayAddress(),
                'state' => strtoupper((string) $model->state),
                'status' => $model->status->label(),
                'price_display' => $model->price_display,
                'price_min' => $model->price_min,
                'price_max' => $model->price_max,
                'agency' => $model->agency_id !== null,
                'auction' => $model->sale_method?->value === 'auction',
            ],
            'sealed_until' => $sealed?->toIso8601String(),
            'summary' => $sealed !== null ? null : self::summary($offers->filter(fn (Offer $o) => $o->isOpen())),
            'offers' => array_values($offers->map(fn (Offer $o) => [
                'id' => $o->id,
                'buyer' => $o->contact?->displayName() ?? 'Buyer',
                'status' => $o->status,
                'label' => $o->statusLabel(),
                'awaiting' => $o->awaiting,
                'open' => $o->isOpen(),
                'deferred' => $o->deferred_at !== null,
                'source' => $o->source,
                'confirmed' => $o->buyer_confirmed_at !== null,
                'mobile_verified' => $o->mobile_verified_at !== null,
                'risk' => app(TrustSignals::class)->riskFor($o->contact), // fake-buyer warning (Sprint 17.5)
                'visits' => (int) ($visits[$o->contact_id] ?? 0),
                'final_confirmed' => $o->final_confirmed_at !== null,
                'in_round' => $round !== null && $o->offer_round_id === $round->id,
                'conditions_count' => count($o->current->conditions ?? []),
                'terms' => $sealed !== null ? null : OfferTerms::present($o->current),
                'net_cents' => $sealed !== null || $o->current === null ? null : app(NetProceeds::class)->calculate($model, $o->current->price_cents, $netInputs)['net_cents'],
                'history' => $sealed !== null ? [] : $this->history($o),
                'identity' => ($id = BuyerIdentity::current($o->contact)) === null ? null : [
                    'verified' => true,
                    'method' => $id->label(),
                    'record' => $o->status === 'accepted' && $model->agency_id !== null
                        ? $id->label().' on '.$id->verified_at?->setTimezone('Australia/Sydney')->format('j M Y').' ('.$id->name().'). A supporting record for your AML/CTF customer due diligence; whether you can rely on it depends on your own AML/CTF program.'
                        : null,
                ],
                'finance' => ($badge = FinanceProofs::badgeFor($o)) === null ? null : ['kind' => 'finance', 'text' => $badge],
                'at' => $o->created_at->toIso8601String(),
            ])->all()),
            'round' => $round === null ? null : ['deadline' => $round->deadline->toIso8601String(), 'sealed' => $round->sealed, 'running' => $round->isRunning()],
            'settings' => [
                'transparency' => $settings->transparency,
                'notify_earlier' => $settings->notify_earlier,
                'require_id' => $settings->require_id_to_offer ? 'offer' : ($settings->require_id ? 'accept' : 'off'),
                'agency_default' => $area === 'agency' ? (string) ($model->agency->offer_require_id ?? 'off') : null,
                'notify_required' => $model->agency_id !== null && strtoupper((string) $model->state) === 'NSW',
                'vendor' => $settings->vendor === null ? null : ['name' => $settings->vendor->name, 'email' => $settings->vendor->email, 'mode' => $settings->vendor_mode, 'instructions' => $settings->vendor_instructions],
                'price_update' => $settings->price_update_due_at === null ? null : [
                    'price' => intdiv((int) $settings->price_update_cents, 100),
                    'due_at' => $settings->price_update_due_at->toIso8601String(),
                    'required' => $model->agency_id !== null,
                ],
            ],
            'transparency_options' => ListingOfferSettings::TRANSPARENCY,
            'conditions' => OfferVersion::CONDITIONS,
        ]);
    }

    /** Accept, decline, put aside or bring back an offer. */
    public function respond(Request $request, int $offer): RedirectResponse
    {
        $model = $this->offer($request, $offer);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline', 'defer', 'undefer'])], 'reason' => ['nullable', 'string', 'max:500']]);
        $by = $this->authUser($request);
        $role = $this->role($request);
        $status = match ($data['action']) {
            'accept' => $this->accepted($model, $role, $by),
            'decline' => $this->room->decline($model, $role, $by, $data['reason'] ?? null) ?? 'Offer declined. The buyer has been told.',
            default => $this->deferred($model, $data['action'] === 'defer', $role, $by),
        };

        return back()->with('status', $status);
    }

    public function counter(Request $request, int $offer): RedirectResponse
    {
        $model = $this->offer($request, $offer);
        $this->room->counter($model, OfferTerms::from($request->validate(OfferTerms::rules())), $this->role($request), $this->authUser($request));

        return back()->with('status', 'Counter-offer sent. The buyer can accept it, offer different terms or decline.');
    }

    public function fellThrough(Request $request, int $offer): RedirectResponse
    {
        $model = $this->offer($request, $offer);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'tell_others' => ['boolean']]);
        $this->room->fellThrough($model, $this->role($request), $this->authUser($request), (string) $data['reason'], (bool) ($data['tell_others'] ?? false));

        return back()->with('status', 'Recorded. The listing is back on the market.');
    }

    public function round(Request $request, string $listing): RedirectResponse
    {
        $model = $this->roomListing($request, $listing);
        $data = $request->validate(['deadline' => ['required', 'date'], 'sealed' => ['boolean'], 'message' => ['nullable', 'string', 'max:1000']]);
        $this->room->startRound($model, Carbon::parse((string) $data['deadline'], 'Australia/Sydney')->utc(), (bool) ($data['sealed'] ?? true), $data['message'] ?? null, $this->authUser($request));

        return back()->with('status', 'Every buyer with an open offer has been asked for their best and final.');
    }

    public function settings(Request $request, string $listing): RedirectResponse
    {
        $model = $this->roomListing($request, $listing);
        $data = $request->validate([
            'transparency' => ['required', Rule::in(array_keys(ListingOfferSettings::TRANSPARENCY))],
            'notify_earlier' => ['required', 'boolean'],
            'require_id' => ['sometimes', Rule::in(['off', 'accept', 'offer'])],
            'agency_default' => ['sometimes', 'boolean'],
        ]);
        $by = $this->authUser($request);
        $this->room->setTransparency($model, (string) $data['transparency'], $by);
        $settings = ListingOfferSettings::for($model->id);
        if (isset($data['require_id'])) {
            $settings->fill(['require_id' => $data['require_id'] !== 'off', 'require_id_to_offer' => $data['require_id'] === 'offer'])->save();
            if (($data['agency_default'] ?? false) && $this->area($request) === 'agency' && $model->agency !== null) {
                $model->agency->forceFill(['offer_require_id' => $data['require_id'] === 'off' ? null : $data['require_id']])->save();
            }
        }
        if ($settings->notify_earlier !== (bool) $data['notify_earlier']) {
            $settings->fill(['notify_earlier' => (bool) $data['notify_earlier']])->save();
            app(AuditLogger::class)->log('offers.notify_earlier_changed', $model, [], ['notify_earlier' => (bool) $data['notify_earlier']], $by);
        }

        return back()->with('status', 'Offer settings saved.');
    }

    /** Agency listings: who the vendor is, how they respond, and their written instructions. */
    public function vendor(Request $request, string $listing): RedirectResponse
    {
        abort_if($this->area($request) === 'seller', 404);
        $model = $this->roomListing($request, $listing);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'mode' => ['required', Rule::in(['agent_responds', 'vendor_responds'])],
            'not_pre_auction' => ['boolean'],
            'below' => ['nullable', 'integer', 'min:0'],
            'how' => ['nullable', 'required_if:not_pre_auction,true', 'string', 'max:200'],
        ], ['how.required_if' => 'Say how the vendor gave this instruction in writing (for example "email, 3 Dec").']);
        $this->room->setVendor($model, [
            'name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null, 'mode' => (string) $data['mode'],
            'not_pre_auction' => (bool) ($data['not_pre_auction'] ?? false), 'below' => isset($data['below']) ? (int) $data['below'] : null, 'how' => $data['how'] ?? null,
        ], $this->authUser($request));

        return back()->with('status', 'Vendor saved. They have been sent their offers link.');
    }

    /** Victoria: raise the advertised price after a rejected written offer. */
    public function price(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate(['price_min' => ['required', 'integer', 'min:1000'], 'price_max' => ['nullable', 'integer'], 'price_display' => ['required', 'string', 'max:60']]);
        $this->room->updatePrice($model, (int) $data['price_min'], isset($data['price_max']) ? (int) $data['price_max'] : null, (string) $data['price_display'], $this->authUser($request));

        return back()->with('status', 'Price updated on '.Brand::name().'. The portals update within minutes.');
    }

    public function register(Request $request, string $listing, OfferRegister $register): HttpResponse
    {
        $model = $this->roomListing($request, $listing);
        app(AuditLogger::class)->log('offers.register_downloaded', $model, [], [], $this->authUser($request));

        return response($register->pdf($model), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="offers-register-'.$model->public_id.'.pdf"',
        ]);
    }

    /**
     * Plain words from the offers only. It never says which offer to accept.
     *
     * @param  Collection<int, Offer>  $open
     */
    public static function summary(Collection $open): ?string
    {
        $open = $open->filter(fn (Offer $o) => $o->current !== null)->values();
        if ($open->isEmpty()) {
            return null;
        }
        $describe = fn (Offer $o) => $o->current?->priceText().', '.(($o->current?->conditionsText() ?? '') === 'No conditions' ? 'unconditional' : str_replace('Subject to', 'subject to', (string) $o->current?->conditionsText()))
            .($o->current?->settlement_days !== null ? ', '.$o->current->settlement_days.'-day settlement' : '');
        $highest = $open->sortByDesc(fn (Offer $o) => $o->current->price_cents ?? 0)->first();
        $cleanest = $open->sortBy([fn (Offer $a, Offer $b) => count($a->current->conditions ?? []) <=> count($b->current->conditions ?? []), fn (Offer $a, Offer $b) => ($b->current->price_cents ?? 0) <=> ($a->current->price_cents ?? 0)])->first();
        if ($open->count() === 1 || $highest === null || $cleanest === null) {
            return '1 open offer: '.$describe($open->first()).'.';
        }
        $text = $open->count().' open offers. Highest: '.$describe($highest).'.';
        if ($cleanest->id !== $highest->id) {
            $text .= ' Fewest conditions: '.$describe($cleanest).'.';
        }

        return $text;
    }

    /**
     * @return list<array{at: string, text: string}>
     */
    private function history(Offer $offer): array
    {
        $who = ['buyer' => 'Buyer', 'seller' => 'Seller', 'agent' => 'Agent', 'vendor' => 'Vendor'];
        $events = [];
        foreach ($offer->versions as $v) {
            $events[] = ['at' => $v->created_at->toIso8601String(), 'text' => ($who[$v->made_by] ?? 'Someone').': '.$v->priceText().' · '.$v->conditionsText()];
        }
        foreach ($offer->responses as $r) {
            if ($r->action !== 'counter') {
                $events[] = ['at' => $r->created_at->toIso8601String(), 'text' => (OfferResponse::ACTIONS[$r->action] ?? $r->action).($r->role === 'buyer' ? ' by the buyer' : ($r->role === 'vendor' ? ' by the vendor' : ' by '.($r->user->name ?? 'the seller'))).($r->reason !== null ? ': '.$r->reason : '')];
            }
        }
        usort($events, fn (array $a, array $b) => strcmp($a['at'], $b['at']));

        return $events;
    }

    private function accepted(Offer $offer, string $role, User $by): string
    {
        $this->room->accept($offer, $role, $by);

        return 'Offer accepted, subject to contract. The listing is now under offer and the other buyers have been told.';
    }

    private function deferred(Offer $offer, bool $defer, string $role, User $by): string
    {
        $this->room->defer($offer, $defer, $role, $by);

        return $defer ? 'Offer put aside. You can bring it back at any time.' : 'Offer brought back.';
    }

    private function offer(Request $request, int $id): Offer
    {
        $offer = Offer::query()->visible()->with(['listing', 'current', 'contact', 'conversation'])->findOrFail($id);
        $listing = $this->listings->listings($this->authUser($request), $this->area($request), 'offers')->whereKey($offer->listing_id)->first();
        abort_if($listing === null || ! $this->plans->hasRoom($listing), 404);

        return $offer;
    }

    private function roomListing(Request $request, string $publicId): Listing
    {
        $listing = $this->listing($request, $publicId);
        abort_unless($this->plans->hasRoom($listing), 404);

        return $listing;
    }

    private function listing(Request $request, string $publicId): Listing
    {
        return $this->listings->listings($this->authUser($request), $this->area($request), 'offers')->with('package')->where('public_id', $publicId)->firstOrFail();
    }

    private function role(Request $request): string
    {
        return $this->area($request) === 'seller' ? 'seller' : 'agent';
    }

    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, ['seller', 'agent', 'agency'], true), 404);

        return $area;
    }
}
