<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Network\Models\Earning;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\NetworkMembers;
use App\Domain\Network\Payouts;
use App\Domain\Network\Referrals;
use App\Domain\Network\RevenueShare;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** A network agent's referrals, earnings and payout details (Sprint 18.3). */
class ReferralsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly NetworkMembers $members, private readonly Referrals $referrals, private readonly Payouts $payouts) {}

    public static function routes(): void
    {
        Route::get('referrals', [self::class, 'index'])->name('referrals');
        Route::post('referrals', [self::class, 'store'])->middleware('throttle:30,1')->name('referrals.store');
        Route::post('referrals/{referral}/{action}', [self::class, 'respond'])->whereNumber('referral')->whereIn('action', ['accept', 'decline', 'convert'])->name('referrals.respond');
        Route::post('referral-payouts/stripe', [self::class, 'stripe'])->middleware('throttle:10,1')->name('referrals.payouts.stripe');
        Route::get('referral-payouts/return', [self::class, 'stripeReturn'])->name('referrals.payouts.return');
        Route::post('referral-payouts/bank', [self::class, 'bank'])->middleware('throttle:10,1')->name('referrals.payouts.bank');
    }

    public function index(Request $request, RevenueShare $share): Response
    {
        $member = $this->member($request);
        $user = $this->user($request);
        $row = fn (Referral $r) => ['id' => $r->id, 'kind' => $r->kind, 'client' => $r->client_name, 'email' => $r->client_email, 'phone' => $r->client_phone, 'address' => $r->address,
            'notes' => $r->notes, 'status' => $r->status, 'referrer' => $r->referrerName(), 'receiver' => $r->receiver?->name, 'fee_percent' => (float) $r->fee_percent,
            'respond_by' => $r->respond_by?->toIso8601String(), 'at' => $r->created_at?->toIso8601String()];
        $earnings = Earning::query()->with('source')->where('member_id', $member->id)->where('status', '!=', 'cancelled')->latest('earned_at')->limit(100)->get();
        $storefront = $member->agency->storefront;
        $network = $this->members->network($member->agency);

        return Inertia::render('areas/agent/referrals', [
            'received' => Referral::query()->with(['referrer', 'receiver'])->where('agency_id', $member->agency_id)->where('receiver_user_id', $user->id)->latest('id')->limit(50)->get()->map($row)->values(),
            'sent' => Referral::query()->with(['referrer', 'receiver'])->where('referrer_member_id', $member->id)->latest('id')->limit(50)->get()->map($row)->values(),
            'earnings' => $earnings->map(fn (Earning $e) => $e->toRow())->values(),
            'totals' => ['pending' => (int) $earnings->where('status', 'pending')->sum(fn (Earning $e) => $e->total()), 'paid' => (int) $earnings->where('status', 'paid')->sum(fn (Earning $e) => $e->total())],
            'agents' => AgencyMembership::query()->where('agency_id', $member->agency_id)->where('status', 'active')->where('user_id', '!=', $user->id)->with('user')->get()
                ->map(fn (AgencyMembership $m) => ['id' => $m->user_id, 'name' => (string) $m->user?->name])->sortBy('name')->values(),
            'listings' => Listing::acrossAgencies()->where('agency_id', $member->agency_id)->whereIn('status', [ListingStatus::UnderOffer->value, ListingStatus::Sold->value])
                ->where('updated_at', '>=', now()->subMonths(6))->latest('updated_at')->limit(100)->get()->map(fn (Listing $l) => ['id' => $l->public_id, 'address' => $l->displayAddress()])->values(),
            'fees' => ['buyer' => $network->referralFee('buyer'), 'seller' => $network->referralFee('seller'), 'landlord' => $network->referralFee('landlord')],
            'join_link' => $storefront?->url('/join-our-network?ref='.$member->code()),
            'disclosure' => $share->disclosure($member->agency_id) + ['levels' => count($network->levels())],
            'payouts' => ['stripe_ready' => $member->payout_account_ready, 'stripe_started' => $member->payout_account_id !== null, 'bank' => $member->bank_details !== null
                ? ['bsb' => $member->bank_details['bsb'], 'account' => '••••'.substr($member->bank_details['account'], -3), 'name' => $member->bank_details['name']] : null,
                'gst_registered' => $member->gst_registered],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Referral::KINDS))], 'client_name' => ['required', 'string', 'max:120'], 'client_email' => ['nullable', 'email', 'max:190', 'required_without:client_phone'],
            'client_phone' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:2000'],
            'receiver_user_id' => ['nullable', 'integer'], 'consent' => ['accepted'],
        ], ['consent.accepted' => 'Confirm the client agreed to be referred.', 'client_email.required_without' => 'Add an email or a phone number.']);
        $this->referrals->make($this->members->network($member->agency), $data, $member);

        return back()->with('status', 'Referral sent.');
    }

    public function respond(Request $request, int $referral, string $action): RedirectResponse
    {
        $member = $this->member($request);
        $model = Referral::query()->with(['referrer.user', 'receiver'])->where('agency_id', $member->agency_id)->findOrFail($referral);
        $user = $this->user($request);
        if ($action === 'accept') {
            $this->referrals->accept($model, $user);
        } elseif ($action === 'decline') {
            $this->referrals->decline($model, $user, $request->validate(['note' => ['nullable', 'string', 'max:300']])['note'] ?? null);
        } else {
            $listing = Listing::acrossAgencies()->where('agency_id', $member->agency_id)->where('public_id', (string) $request->validate(['listing' => ['required', 'string']])['listing'])->firstOrFail();
            $this->referrals->convert($model, $listing, $user);
        }

        return back()->with('status', match ($action) {
            'accept' => 'Accepted. They\'re in your contacts'.($model->kind === 'buyer' ? '.' : ' and pipeline.'), 'decline' => 'Passed back to the network.', default => 'Recorded. The fee follows that sale when it settles.'
        });
    }

    public function stripe(Request $request): HttpResponse
    {
        $member = $this->member($request);

        return Leave::to($this->payouts->onboardingUrl($member, url('/agent/referral-payouts/return'), url('/agent/referrals')));
    }

    public function stripeReturn(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        $this->payouts->refreshAccount($member);

        return redirect('/agent/referrals')->with('status', $member->refresh()->payout_account_ready ? 'Payouts are set up.' : 'Stripe needs a few more details before you can be paid.');
    }

    public function bank(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate([
            'bsb' => ['nullable', 'regex:/^\d{3}-?\d{3}$/'], 'account' => ['nullable', 'regex:/^\d{5,9}$/', 'required_with:bsb'], 'name' => ['nullable', 'string', 'max:32', 'required_with:bsb'],
            'gst_registered' => ['boolean'],
        ], ['bsb.regex' => 'A BSB is 6 digits.', 'account.regex' => 'An account number is 5 to 9 digits.']);
        $member->forceFill(['gst_registered' => (bool) ($data['gst_registered'] ?? false)]);
        if (filled($data['bsb'] ?? null)) {
            $member->bank_details = ['bsb' => (string) preg_replace('/\D/', '', (string) $data['bsb']), 'account' => (string) $data['account'], 'name' => trim((string) $data['name'])];
        }
        $member->save();

        return back()->with('status', 'Payout details saved.');
    }

    private function member(Request $request): NetworkMember
    {
        $agency = $this->current->get();
        $member = $agency === null ? null : $this->members->memberFor($this->user($request), $agency->id);
        abort_if($member === null || ! in_array($member->status, NetworkMember::CURRENT, true), 404);

        return $member;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
