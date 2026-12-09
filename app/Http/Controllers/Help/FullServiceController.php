<?php

namespace App\Http\Controllers\Help;

use App\Domain\Agency\Models\Agency;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\FullServiceMoves;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\FullServiceMove;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "Change to full service" for private sellers (Sprint 10.5). */
class FullServiceController extends Controller
{
    public function __construct(private readonly FullServiceMoves $moves) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $listings = Listing::acrossAgencies()->where('seller_id', $user->id)->whereNull('agency_id')
            ->whereIn('status', [ListingStatus::Draft->value, ListingStatus::PendingApproval->value, ListingStatus::Active->value, ListingStatus::UnderOffer->value])->latest('id')->get();
        $referral = (int) config('marketplace.referral_bps', 2000) / 100;

        return Inertia::render('help/full-service', [
            'listings' => $listings->map(function (Listing $l) {
                $refund = $this->moves->refundFor($l);

                return [
                    'id' => $l->public_id,
                    'address' => $l->displayAddress(),
                    'options' => $this->moves->options($l),
                    'refund' => $refund['cents'] > 0 ? ['amount' => AgencyService::money($refund['cents']), 'until' => $refund['until']?->format('j F')] : null,
                ];
            })->values(),
            'moves' => FullServiceMove::query()->with(['agency', 'listing'])->where('seller_id', $user->id)->latest('id')->limit(10)->get()->map(function (FullServiceMove $m) {
                $signer = $m->envelope_id !== null ? EnvelopeSigner::query()->where('envelope_id', $m->envelope_id)->where('role', 'seller')->whereNull('signed_at')->first() : null;

                return [
                    'id' => $m->id,
                    'address' => $m->listing->displayAddress(),
                    'agency' => $m->agency->name,
                    'status' => $m->status,
                    'commission' => $m->commission_percent,
                    'marketing' => $m->marketing_cents !== null ? AgencyService::money($m->marketing_cents) : null,
                    'agency_note' => $m->agency_note,
                    'referral' => $m->referralPercent(),
                    'decline_reason' => $m->decline_reason,
                    'refund' => $m->refund_cents > 0 ? AgencyService::money($m->refund_cents) : null,
                    'sign_url' => $m->status === 'agreement_sent' && $signer !== null ? $signer->url() : null,
                ];
            })->values(),
            'referral_percent' => $referral,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['listing' => ['required', 'string', 'max:40'], 'agency_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:1000'], 'agree' => ['accepted']],
            ['agree.accepted' => 'Please confirm you have read how the move works.']);
        $listing = Listing::acrossAgencies()->where('public_id', $data['listing'])->where('seller_id', $user->id)->firstOrFail();
        $agency = Agency::query()->findOrFail((int) $data['agency_id']);
        $this->moves->request($user, $listing, $agency, $data['note'] ?? null);

        return back()->with('status', "Sent to {$agency->name}. They'll reply with their commission and costs.");
    }

    public function cancel(Request $request, FullServiceMove $move): RedirectResponse
    {
        abort_unless($move->seller_id === $this->user($request)->id, 404);
        $this->moves->cancel($move, $this->user($request));

        return back()->with('status', 'Request cancelled.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
