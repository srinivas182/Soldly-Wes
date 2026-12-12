<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Network\Models\Earning;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\PayoutRun;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\NetworkMembers;
use App\Domain\Network\Payouts;
use App\Domain\Network\Referrals;
use App\Domain\Network\RevenueShare;
use App\Domain\Shared\Audit\AuditLogger;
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

/** Referrals, revenue share and payouts for a network (Sprint 18.3). */
class NetworkEarningsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly NetworkMembers $members, private readonly Payouts $payouts, private readonly AuditLogger $audit) {}

    public static function routes(): void
    {
        Route::get('network/earnings', [self::class, 'index'])->name('network.earnings');
        Route::put('network/earnings/settings', [self::class, 'settings'])->name('network.earnings.settings');
        Route::post('network/referrals/{referral}/assign', [self::class, 'assign'])->whereNumber('referral')->name('network.referrals.assign');
        Route::post('network/earnings/{earning}/cancel', [self::class, 'cancel'])->whereNumber('earning')->name('network.earnings.cancel');
        Route::post('network/payouts', [self::class, 'makeRun'])->name('network.payouts.store');
        Route::post('network/payouts/{run}/{action}', [self::class, 'run'])->whereNumber('run')->whereIn('action', ['approve', 'pay', 'cancel', 'paid'])->name('network.payouts.action');
        Route::get('network/payouts/{run}/done', [self::class, 'done'])->whereNumber('run')->name('network.payouts.done');
        Route::get('network/payouts/{run}/aba', [self::class, 'aba'])->whereNumber('run')->name('network.payouts.aba');
    }

    public function index(RevenueShare $share): Response
    {
        $agency = $this->agency();
        $network = $this->members->network($agency);

        return Inertia::render('areas/agency/network-earnings', [
            'settings' => [
                'referral_fees' => ['buyer' => $network->referralFee('buyer'), 'seller' => $network->referralFee('seller'), 'landlord' => $network->referralFee('landlord')],
                'network_share_percent' => (float) $network->network_share_percent, 'recruitment_enabled' => $network->recruitment_enabled,
                'recruitment_levels' => array_map('floatval', $network->recruitment_levels ?? []), 'recruitment_months' => $network->recruitment_months,
                'recruitment_cap' => $network->recruitment_cap_cents !== null ? $network->recruitment_cap_cents / 100 : null, 'payout_mode' => $network->payout_mode,
                'payout_frequency' => $network->payout_frequency, 'payout_min' => $network->payout_min_cents / 100, 'payout_add_gst' => $network->payout_add_gst,
                'legal_review_confirmed_at' => $network->legal_review_confirmed_at?->toIso8601String(), 'max_levels' => RevenueShare::MAX_LEVELS,
                'aba' => $network->aba !== null ? [...$network->aba, 'account' => '••••'.substr($network->aba['account'], -3)] : null,
            ],
            'referrals' => Referral::query()->with(['referrer', 'receiver'])->where('agency_id', $agency->id)->latest('id')->limit(100)->get()->map(fn (Referral $r) => [
                'id' => $r->id, 'kind' => $r->kind, 'client' => $r->client_name, 'referrer' => $r->referrerName(), 'receiver' => $r->receiver?->name, 'status' => $r->status,
                'fee_percent' => (float) $r->fee_percent, 'declined_by' => $r->declined_by ?? [], 'at' => $r->created_at?->toIso8601String(), 'address' => $r->address,
            ])->values(),
            'agents' => AgencyMembership::query()->where('agency_id', $agency->id)->where('status', 'active')->with('user')->get()
                ->map(fn (AgencyMembership $m) => ['id' => $m->user_id, 'name' => (string) $m->user?->name])->sortBy('name')->values(),
            'earnings' => Earning::query()->with('source')->where('agency_id', $agency->id)->whereIn('status', ['pending'])->latest('earned_at')->limit(200)->get()
                ->map(fn (Earning $e) => [...$e->toRow(), 'in_run' => $e->payout_run_id])->values(),
            'runs' => PayoutRun::query()->where('agency_id', $agency->id)->latest('id')->limit(24)->get()->map(fn (PayoutRun $r) => [
                'id' => $r->id, 'status' => $r->status, 'method' => $r->method, 'total_cents' => $r->total_cents, 'count' => $r->count, 'error' => $r->error,
                'created_at' => $r->created_at->toIso8601String(), 'paid_at' => $r->paid_at?->toIso8601String(),
            ])->values(),
            'disclosure' => $share->disclosure($agency->id),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $network = $this->members->network($this->agency());
        $data = $request->validate([
            'referral_fees' => ['required', 'array'], 'referral_fees.buyer' => ['required', 'numeric', 'min:0', 'max:50'], 'referral_fees.seller' => ['required', 'numeric', 'min:0', 'max:50'],
            'referral_fees.landlord' => ['required', 'numeric', 'min:0', 'max:50'], 'network_share_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'recruitment_enabled' => ['boolean'], 'recruitment_levels' => ['array', 'max:'.RevenueShare::MAX_LEVELS], 'recruitment_levels.*' => ['numeric', 'min:0', 'max:100'],
            'recruitment_months' => ['required', 'integer', 'min:1', 'max:240'], 'recruitment_cap' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'payout_mode' => ['required', Rule::in(['approve', 'auto'])], 'payout_frequency' => ['required', Rule::in(['weekly', 'monthly'])],
            'payout_min' => ['required', 'numeric', 'min:0', 'max:100000'], 'payout_add_gst' => ['boolean'], 'legal_review' => ['boolean'],
            'aba' => ['nullable', 'array'], 'aba.user_id' => ['required_with:aba', 'digits:6'], 'aba.bank' => ['required_with:aba', 'alpha', 'size:3'],
            'aba.user_name' => ['required_with:aba', 'string', 'max:26'], 'aba.bsb' => ['required_with:aba', 'regex:/^\d{3}-?\d{3}$/'],
            'aba.account' => ['required_with:aba', 'string', 'max:12'], 'aba.account_name' => ['required_with:aba', 'string', 'max:16'],
        ], ['aba.bsb.regex' => 'A BSB is 6 digits.']);
        $levels = array_values(array_map('floatval', $data['recruitment_levels'] ?? []));
        if (array_sum($levels) > 100) {
            return back()->withErrors(['recruitment_levels' => 'All the levels together can\'t be more than the network\'s whole cut.']);
        }
        $enabled = (bool) ($data['recruitment_enabled'] ?? false) && $levels !== [];
        if ($enabled && ! ($data['legal_review'] ?? false) && $network->legal_review_confirmed_at === null) {
            return back()->withErrors(['legal_review' => 'Confirm your plan has had legal advice before switching revenue share on.']);
        }
        $network->fill([
            'referral_fees' => array_map('floatval', $data['referral_fees']), 'network_share_percent' => $data['network_share_percent'], 'recruitment_enabled' => $enabled,
            'recruitment_levels' => $levels, 'recruitment_months' => (int) $data['recruitment_months'], 'recruitment_cap_cents' => isset($data['recruitment_cap']) ? (int) round((float) $data['recruitment_cap'] * 100) : null,
            'payout_mode' => $data['payout_mode'], 'payout_frequency' => $data['payout_frequency'], 'payout_min_cents' => (int) round((float) $data['payout_min'] * 100),
            'payout_add_gst' => (bool) ($data['payout_add_gst'] ?? false),
        ]);
        if (isset($data['aba']) && ! str_contains((string) $data['aba']['account'], '•')) {
            $network->aba = ['user_id' => (string) $data['aba']['user_id'], 'bank' => strtoupper((string) $data['aba']['bank']), 'user_name' => (string) $data['aba']['user_name'],
                'bsb' => (string) preg_replace('/\D/', '', (string) $data['aba']['bsb']), 'account' => (string) preg_replace('/\D/', '', (string) $data['aba']['account']), 'account_name' => (string) $data['aba']['account_name']];
        }
        $user = $this->user($request);
        if (($data['legal_review'] ?? false) && $network->legal_review_confirmed_at === null) {
            $network->forceFill(['legal_review_confirmed_at' => now(), 'legal_review_by' => $user->id]);
        }
        $changes = $network->getDirty();
        unset($changes['aba']);
        $network->save();
        $this->audit->log('network.revenue_share_settings', $network->agency, [], $changes, $user);

        return back()->with('status', 'Referral and revenue share settings saved. They apply to sales that settle from now.');
    }

    public function assign(Request $request, int $referral, Referrals $referrals): RedirectResponse
    {
        $model = Referral::query()->with('referrer')->where('agency_id', $this->agency()->id)->findOrFail($referral);
        $referrals->assign($model, (int) $request->validate(['receiver_user_id' => ['required', 'integer']])['receiver_user_id'], $this->user($request));

        return back()->with('status', 'Referral offered. They have 48 hours to accept.');
    }

    public function cancel(Request $request, int $earning, RevenueShare $share): RedirectResponse
    {
        $share->cancel(Earning::query()->with('member.agency')->where('agency_id', $this->agency()->id)->findOrFail($earning), $this->user($request));

        return back()->with('status', 'Earning cancelled.');
    }

    public function makeRun(Request $request): RedirectResponse
    {
        $method = $request->validate(['method' => ['required', Rule::in(['stripe', 'aba'])]])['method'];
        $network = Network::query()->where('agency_id', $this->agency()->id)->with('agency')->firstOrFail();
        $run = $this->payouts->make($network, $method, $this->user($request));

        return back()->with('status', $run === null ? 'Nothing to pay yet: no agent is owed the minimum and set up to be paid this way.' : 'Payout run '.$run->id.' made.');
    }

    public function run(Request $request, int $run, string $action): HttpResponse
    {
        $model = $this->find($run);
        $user = $this->user($request);
        match ($action) {
            'approve' => $this->payouts->approve($model, $user),
            'cancel' => $this->payouts->cancel($model, $user),
            'paid' => $this->payouts->markPaid($model, $user),
            default => null,
        };
        if ($action === 'pay') {
            return Leave::to($this->payouts->fundUrl($model, url("/agency/network/payouts/{$model->id}/done"), url('/agency/network/earnings')));
        }

        return back()->with('status', match ($action) {
            'approve' => 'Approved. Now pay it.', 'cancel' => 'Run cancelled. Its earnings go into the next run.', default => 'Marked as paid.'
        });
    }

    public function done(int $run): RedirectResponse
    {
        $model = $this->find($run);
        $this->payouts->confirm($model);

        return redirect('/agency/network/earnings')->with('status', $model->refresh()->status === 'paid' ? 'Paid. Each agent\'s share is on its way.' : 'Waiting for Stripe to confirm the payment.');
    }

    public function aba(int $run): HttpResponse
    {
        $model = $this->find($run);

        return response($this->payouts->aba($model), 200, ['Content-Type' => 'text/plain', 'Content-Disposition' => 'attachment; filename="payout-run-'.$model->id.'.aba"']);
    }

    private function find(int $run): PayoutRun
    {
        return PayoutRun::query()->with('agency')->where('agency_id', $this->agency()->id)->findOrFail($run);
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);

        return $agency;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
