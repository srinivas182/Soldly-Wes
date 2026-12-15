<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerPayout;
use App\Domain\Partners\PartnerPayouts;
use App\Domain\Partners\PartnerSettings;
use App\Domain\Partners\PartnerStats;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** HQ: the referral programme (Sprint 40.3 settings and payouts; 40.4 partners and leaderboard). */
class PartnersController extends Controller
{
    public function __construct(private readonly PartnerSettings $settings, private readonly PartnerPayouts $payouts) {}

    public static function routes(): void
    {
        Route::get('partners', [self::class, 'index'])->name('partners.index');
        Route::put('partners/settings', [self::class, 'settings'])->name('partners.settings');
        Route::put('partners/bank', [self::class, 'bank'])->name('partners.bank');
        Route::post('partners/payouts/generate', [self::class, 'generate'])->middleware('throttle:5,1')->name('partners.payouts.generate');
        Route::post('partners/payouts/approve-all', [self::class, 'approveAll'])->middleware('throttle:5,1')->name('partners.payouts.approve-all');
        Route::post('partners/payouts/{payout}/approve', [self::class, 'approve'])->whereNumber('payout')->name('partners.payouts.approve');
        Route::post('partners/payouts/{payout}/cancel', [self::class, 'cancel'])->whereNumber('payout')->name('partners.payouts.cancel');
        Route::post('partners/payouts/{payout}/paid', [self::class, 'paid'])->whereNumber('payout')->name('partners.payouts.paid');
        Route::get('partners/payouts/bank-file', [self::class, 'bankFile'])->name('partners.payouts.bank-file');
        Route::put('partners/sre-members', [self::class, 'sreMembers'])->name('partners.sre-members'); // Sprint 43.2
        Route::put('partners/{partner}', [self::class, 'update'])->whereNumber('partner')->name('partners.update'); // Sprint 40.4
    }

    public function index(Request $request, Settings $store): Response
    {
        $status = $request->query('status');
        $bank = (array) $store->get('partners.bank', []);

        // Sprint 40.4: partners with their funnel, filters, and the leaderboard.
        $period = in_array($request->query('period'), ['month', '90', 'all'], true) ? (string) $request->query('period') : 'month';
        $from = match ($period) {
            'month' => now('Australia/Sydney')->startOfMonth()->utc(),
            '90' => now()->subDays(90),
            default => null,
        };
        $agencyId = is_numeric($request->query('agency')) ? (int) $request->query('agency') : null;
        $kind = in_array($request->query('kind'), ['agency', 'agent', 'partner', 'sre'], true) ? (string) $request->query('kind') : null;
        $search = is_string($request->query('q')) ? mb_substr($request->query('q'), 0, 80) : null;
        $stats = app(PartnerStats::class);

        return Inertia::render('admin/partners', [
            'list' => $stats->rows(['agency_id' => $agencyId, 'kind' => $kind, 'search' => $search, 'from' => $from], 100),
            'funnel' => $stats->totals($from),
            'leaderboard' => $stats->rows(['from' => $from], 10)->filter(fn (array $r) => $r['leads'] + $r['converted'] + $r['earned_cents'] > 0)->values(),
            'filters' => ['period' => $period, 'agency' => $agencyId, 'kind' => $kind, 'q' => $search],
            'agencies' => Agency::query()->whereIn('id', Partner::query()->whereNotNull('agency_id')->select('agency_id'))->orderBy('name')->get(['id', 'name'])->map(fn (Agency $a) => ['id' => $a->id, 'name' => $a->name])->values(),
            'settings' => $this->settings->all(),
            'sreMembers' => ['total' => Partner::query()->where('kind', 'sre')->count(), 'active' => Partner::query()->where('kind', 'sre')->where('status', 'active')->count()],
            'bank' => ['bank' => $bank['bank'] ?? '', 'user_name' => $bank['user_name'] ?? '', 'user_id' => $bank['user_id'] ?? '', 'bsb' => $bank['bsb'] ?? '', 'account' => $bank['account'] ?? '', 'account_name' => $bank['account_name'] ?? ''],
            'payouts' => PartnerPayout::query()->with(['partner.agency', 'partner.user'])
                ->when(is_string($status) && $status !== '', fn ($q) => $q->where('status', $status))
                ->latest('id')->limit(100)->get()->map(fn (PartnerPayout $p) => [
                    'id' => $p->id, 'partner' => $p->partner->displayName(), 'kind' => $p->partner->kind, 'period' => $p->period, 'amount_cents' => $p->amount_cents,
                    'method' => $p->method, 'status' => $p->status, 'statement' => $p->statement_number, 'error' => $p->error, 'abn' => $p->partner->abn,
                    'ready_to_pay' => $p->method === 'bank' ? $p->partner->bank_details !== null : $p->partner->payout_account_ready,
                ])->values(),
            'filter' => is_string($status) ? $status : null,
            'totals' => [
                'ready' => (int) PartnerPayout::query()->where('status', 'ready')->sum('amount_cents'),
                'approved_bank' => (int) PartnerPayout::query()->where('status', 'approved')->where('method', 'bank')->sum('amount_cents'),
                'paid' => (int) PartnerPayout::query()->where('status', 'paid')->sum('amount_cents'),
            ],
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'rates' => ['required', 'array'], 'rates.agency' => ['required', 'numeric', 'min:0', 'max:100'], 'rates.agent' => ['required', 'numeric', 'min:0', 'max:100'], 'rates.partner' => ['required', 'numeric', 'min:0', 'max:100'],
            'term_months' => ['nullable', 'integer', 'min:1', 'max:240'], 'cookie_days' => ['required', 'integer', 'min:1', 'max:365'],
            'hold_days' => ['required', 'integer', 'min:0', 'max:120'], 'min_payout' => ['required', 'numeric', 'min:0', 'max:100000'],
            'frequency' => ['required', Rule::in(['monthly', 'weekly'])], 'payout_day' => ['required', 'integer', 'min:1', 'max:28'],
            'method' => ['required', Rule::in(['stripe', 'bank'])], 'auto_approve' => ['required', 'boolean'], 'agent_leaderboard' => ['required', 'boolean'],
        ]);
        $this->settings->save([...$d, 'min_payout_cents' => (int) round((float) $d['min_payout'] * 100), 'rates' => array_map('floatval', $d['rates'])]);

        return back()->with('status', 'Referral programme saved. New rates and terms apply to new referrals; existing ones keep theirs.');
    }

    public function bank(Request $request, Settings $store): RedirectResponse
    {
        $store->set('partners.bank', $request->validate([
            'bank' => ['required', 'string', 'size:3'], 'user_name' => ['required', 'string', 'max:26'], 'user_id' => ['required', 'digits:6'],
            'bsb' => ['required', 'regex:/^[0-9 -]{6,7}$/'], 'account' => ['required', 'regex:/^[0-9 ]{5,12}$/'], 'account_name' => ['required', 'string', 'max:16'],
        ]));

        return back()->with('status', 'Bank file details saved.');
    }

    public function generate(): RedirectResponse
    {
        $made = $this->payouts->generate();

        return back()->with('status', $made->isEmpty() ? 'No partner has reached the minimum yet.' : $made->count().' payouts made, partners told.');
    }

    public function approve(Request $request, int $payout): RedirectResponse
    {
        $this->payouts->approve(PartnerPayout::query()->findOrFail($payout), $this->me($request));

        return back()->with('status', 'Payout approved.');
    }

    public function approveAll(Request $request): RedirectResponse
    {
        $n = 0;
        foreach (PartnerPayout::query()->where('status', 'ready')->get() as $p) {
            $this->payouts->approve($p, $this->me($request));
            $n++;
        }

        return back()->with('status', "{$n} payouts approved.");
    }

    public function cancel(Request $request, int $payout): RedirectResponse
    {
        $this->payouts->cancel(PartnerPayout::query()->findOrFail($payout), $this->me($request));

        return back()->with('status', 'Payout cancelled; the commission is back in the wallet.');
    }

    public function paid(Request $request, int $payout): RedirectResponse
    {
        $this->payouts->markPaid(PartnerPayout::query()->findOrFail($payout), $this->me($request));

        return back()->with('status', 'Marked as paid; the partner has been told.');
    }

    /** HQ sets one partner's own rate (for new referrals) or pauses them. */
    /** HQ pauses or resumes every socialrealestate.ai member's link at once (Sprint 43.2). */
    public function sreMembers(Request $request): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $n = Partner::query()->where('kind', 'sre')->update(['status' => $data['active'] ? 'active' : 'paused']);
        app(AuditLogger::class)->log('partners.sre_members_switched', null, [], ['active' => (bool) $data['active'], 'count' => $n], $this->me($request));

        return back()->with('status', $data['active'] ? 'socialrealestate.ai members\' links are on.' : 'socialrealestate.ai members\' links are paused.');
    }

    public function update(Request $request, int $partner): RedirectResponse
    {
        $model = Partner::query()->findOrFail($partner);
        $data = $request->validate(['rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'status' => ['required', Rule::in(['active', 'paused'])]]);
        $old = ['rate_percent' => $model->rate_percent, 'status' => $model->status];
        $model->forceFill(['rate_percent' => $data['rate_percent'] ?? null, 'status' => $data['status']])->save();
        app(AuditLogger::class)->log('partners.partner_changed', $model, $old, $data, $this->me($request));

        return back()->with('status', 'Partner saved.');
    }

    public function bankFile(): SymfonyResponse
    {
        return response($this->payouts->aba(), 200, ['Content-Type' => 'text/plain', 'Content-Disposition' => 'attachment; filename="partner-payouts-'.now('Australia/Sydney')->format('Y-m-d').'.aba"']);
    }

    private function me(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 403);

        return $u;
    }
}
