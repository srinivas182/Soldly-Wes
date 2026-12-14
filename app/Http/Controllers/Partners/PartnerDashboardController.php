<?php

namespace App\Http\Controllers\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Onboarding\AbnLookup;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerPayout;
use App\Domain\Partners\Models\PartnerReferral;
use App\Domain\Partners\PartnerCommissions;
use App\Domain\Partners\PartnerPayouts;
use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Domain\Partners\PartnerStatement;
use App\Domain\Partners\PartnerStats;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** "Refer and earn" (Sprint 40): every agency and agent's partner page, with their link, code and numbers. */
class PartnerDashboardController extends Controller
{
    public function __construct(private readonly Partners $partners, private readonly PartnerSettings $settings, private readonly CurrentAgency $current) {}

    public static function routes(string $area): void
    {
        // In the agency and agent areas it is /{area}/partner; outside partners have their own area at /partner (Sprint 40.4).
        $b = $area === 'partner' ? '' : 'partner/';
        Route::get($area === 'partner' ? '/' : 'partner', [self::class, 'show'])->defaults('area', $area)->name('partner.show');
        // Payout details and statements (Sprint 40.3)
        Route::put($b.'payout-details', [self::class, 'details'])->defaults('area', $area)->name('partner.details');
        Route::post($b.'payout-account', [self::class, 'payoutAccount'])->defaults('area', $area)->middleware('throttle:10,1')->name('partner.payout-account');
        Route::get($b.'payout-account/return', [self::class, 'payoutReturn'])->defaults('area', $area)->name('partner.payout-return');
        Route::get($b.'statements/{payout}', [self::class, 'statement'])->defaults('area', $area)->whereNumber('payout')->name('partner.statement');
    }

    /** The partner for this page; payout details for an agency only by its principal. */
    private function partnerFor(Request $request, bool $manage = false): Partner
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $area = (string) $request->route('area');
        if ($area === 'partner') {
            return $this->partners->forOutsider($user);
        }
        $agencyId = (int) $this->current->id();
        if ($area === 'agency') {
            abort_if($manage && $this->current->role() !== AgencyRole::Principal, 403);

            return $this->partners->forPerson($user, $agencyId, $this->current->role());
        }

        return $this->partners->forAgent($user, $agencyId);
    }

    public function details(Request $request): RedirectResponse
    {
        $partner = $this->partnerFor($request, manage: true);
        $data = $request->validate([
            'abn' => ['required', 'string', 'regex:/^[0-9 ]{11,14}$/'], 'gst_registered' => ['required', 'boolean'],
            'bsb' => ['nullable', 'string', 'regex:/^[0-9 -]{6,7}$/'], 'account' => ['nullable', 'string', 'regex:/^[0-9 ]{5,12}$/'], 'account_name' => ['nullable', 'string', 'max:32'],
        ]);
        $digits = (string) preg_replace('/\D/', '', $data['abn']);
        if (AbnLookup::normalise($digits) === null) {
            throw ValidationException::withMessages(['abn' => 'That ABN doesn’t look right. Check the 11 digits.']);
        }
        $bank = filled($data['bsb'] ?? null) && filled($data['account'] ?? null) && filled($data['account_name'] ?? null)
            ? ['bsb' => (string) $data['bsb'], 'account' => (string) $data['account'], 'name' => (string) $data['account_name']] : $partner->bank_details;
        $partner->forceFill(['abn' => AbnLookup::format($digits), 'gst_registered' => (bool) $data['gst_registered'], 'bank_details' => $bank])->save();

        return back()->with('status', 'Payout details saved.');
    }

    public function payoutAccount(Request $request): SymfonyResponse
    {
        $partner = $this->partnerFor($request, manage: true);
        $area = (string) $request->route('area');
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $url = app(PartnerPayouts::class)->onboardingUrl($partner, $user->email, url("/{$area}/partner/payout-account/return"), url("/{$area}/partner"));

        return Inertia::location($url);
    }

    public function payoutReturn(Request $request): RedirectResponse
    {
        $partner = $this->partnerFor($request, manage: true);
        app(PartnerPayouts::class)->refreshAccount($partner);

        return redirect('/'.$request->route('area').'/partner')->with('status', $partner->refresh()->payout_account_ready ? 'Your payout account is ready.' : 'Stripe is still checking your details.');
    }

    /** A payout statement: a recipient-created tax invoice when the partner is registered for GST. */
    public function statement(Request $request, int $payout): Response
    {
        $partner = $this->partnerFor($request);
        $model = PartnerPayout::query()->where('partner_id', $partner->id)->findOrFail($payout);

        return Inertia::render('partners/statement', PartnerStatement::for($model));
    }

    public function show(Request $request): Response
    {
        $area = (string) $request->route('area');
        $partner = $this->partnerFor($request);
        $page = $this->page($partner, $area);
        // Leaderboards (Sprint 40.4): a principal sees their agents; agents only if HQ allows it.
        if ($partner->agency_id !== null && ($partner->kind === 'agency' || $this->settings->all()['agent_leaderboard'])) {
            $page['leaderboard'] = app(PartnerStats::class)->rows(['agency_id' => $partner->agency_id, 'kind' => 'agent', 'from' => now('Australia/Sydney')->startOfMonth()->utc()], 20)
                ->map(fn (array $r) => ['name' => $r['name'], 'clicks' => $r['clicks'], 'leads' => $r['leads'], 'converted' => $r['converted'], 'earned_cents' => $r['earned_cents']])->values();
        }

        return Inertia::render('partners/dashboard', $page);
    }

    /** @return array<string, mixed> */
    public function page(Partner $partner, string $area): array
    {
        $config = $this->settings->all();

        return [
            'area' => $area,
            'enabled' => $config['enabled'],
            'partner' => ['code' => $partner->code, 'link' => $partner->link(), 'kind' => $partner->kind, 'name' => $partner->displayName(), 'status' => $partner->status],
            'rate' => $this->partners->rateFor($partner),
            'term' => $config['term_months'],
            'funnel' => $this->partners->funnel($partner),
            'wallet' => app(PartnerCommissions::class)->wallet($partner), // Sprint 40.2
            // Sprint 40.3: how they're paid, and their payouts
            'payout' => ['abn' => $partner->abn, 'gst_registered' => $partner->gst_registered, 'method' => $config['method'], 'account_ready' => $partner->payout_account_ready, 'has_account' => $partner->payout_account_id !== null,
                'bank' => $partner->bank_details !== null ? ['bsb' => $partner->bank_details['bsb'], 'account_end' => substr((string) preg_replace('/\D/', '', $partner->bank_details['account']), -3), 'name' => $partner->bank_details['name']] : null,
                'min_cents' => $config['min_payout_cents'], 'hold_days' => $config['hold_days'], 'frequency' => $config['frequency'], 'day' => $config['payout_day']],
            'payouts' => PartnerPayout::query()->where('partner_id', $partner->id)->latest('id')->limit(24)->get()->map(fn (PartnerPayout $p) => [
                'id' => $p->id, 'period' => $p->period, 'amount_cents' => $p->amount_cents, 'status' => $p->status, 'statement' => $p->statement_number,
                'paid_at' => $p->paid_at?->toIso8601String(), 'error' => $p->error,
            ])->values(),
            'canManage' => $area !== 'agency' || $this->current->role() === AgencyRole::Principal,
            'referrals' => PartnerReferral::query()->with('agency')->where('partner_id', $partner->id)->latest('id')->limit(50)->get()->map(fn (PartnerReferral $r) => [
                'id' => $r->id, 'name' => $r->agency->name ?? $r->lead_name ?? 'Lead', 'stage' => $r->stage(), 'source' => $r->source,
                'rate' => $r->rate_percent, 'since' => $r->created_at->toIso8601String(),
            ])->values(),
        ];
    }
}
