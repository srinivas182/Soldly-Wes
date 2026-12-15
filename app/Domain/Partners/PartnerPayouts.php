<?php

namespace App\Domain\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerCommission;
use App\Domain\Partners\Models\PartnerPayout;
use App\Domain\Partners\Notifications\PartnerPayoutNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\SreReferrers;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Paying partners (Sprint 40.3, owner decision 4): on HQ's schedule a payout is made for every
 * partner whose wallet reaches HQ's minimum; HQ approves (or payouts are approved automatically);
 * Stripe sends it to the partner's bank, or HQ pays a bank file. Each payout has a statement.
 */
class PartnerPayouts
{
    public function __construct(
        private readonly PartnerSettings $settings,
        private readonly StripeClient $stripe,
        private readonly AuditLogger $audit,
        private readonly Settings $store,
    ) {}

    /** Daily: make payouts when it is HQ's payout day. */
    public function due(): int
    {
        $c = $this->settings->all();
        $today = now('Australia/Sydney');
        $isDay = $c['frequency'] === 'weekly' ? $today->dayOfWeekIso === min(7, $c['payout_day']) : $today->day === $c['payout_day'];

        return $isDay ? $this->generate()->count() : 0;
    }

    /**
     * A payout for each partner whose available commission reaches the minimum.
     *
     * @return Collection<int, PartnerPayout>
     */
    public function generate(): Collection
    {
        $c = $this->settings->all();
        $period = now('Australia/Sydney')->format($c['frequency'] === 'weekly' ? 'Y-\WW' : 'Y-m');
        $made = collect();
        $totals = DB::table('partner_commissions')->where('status', 'available')->whereNull('partner_payout_id')
            ->selectRaw('partner_id, sum(amount_cents) as total')->groupBy('partner_id')->pluck('total', 'partner_id');
        foreach ($totals as $partnerId => $total) {
            $partner = Partner::query()->find($partnerId);
            if ($partner === null || $partner->status !== 'active' || (int) $total < max(1, $c['min_payout_cents'])) {
                continue;
            }
            $payout = DB::transaction(function () use ($partner, $period, $c): ?PartnerPayout {
                $ids = PartnerCommission::query()->where('partner_id', $partner->id)->where('status', 'available')->whereNull('partner_payout_id')->lockForUpdate()->pluck('id');
                $amount = (int) PartnerCommission::query()->whereIn('id', $ids)->sum('amount_cents');
                if ($amount < max(1, $c['min_payout_cents'])) {
                    return null;
                }
                $payout = PartnerPayout::query()->create(['partner_id' => $partner->id, 'period' => $period, 'amount_cents' => $amount, 'method' => $partner->kind === 'sre' ? 'stripe' : $c['method'], 'status' => 'ready']);
                $payout->forceFill(['statement_number' => 'RP-'.now('Australia/Sydney')->format('ym').'-'.str_pad((string) $payout->id, 5, '0', STR_PAD_LEFT)])->save();
                PartnerCommission::query()->whereIn('id', $ids)->update(['partner_payout_id' => $payout->id]);

                return $payout;
            });
            if ($payout === null) {
                continue;
            }
            $made->push($payout);
            $this->tell($payout, 'ready');
        }
        if ($made->isNotEmpty()) {
            $this->audit->log('partners.payouts_made', null, [], ['count' => $made->count(), 'total' => $made->sum('amount_cents')]);
            if ($c['auto_approve']) {
                $made->each(fn (PartnerPayout $p) => $this->approve($p, null));
            }
        }

        return $made;
    }

    /** HQ approves a payout: Stripe sends it now, or it waits in HQ's bank file. */
    public function approve(PartnerPayout $payout, ?User $by): void
    {
        if (! in_array($payout->status, ['ready', 'failed'], true)) {
            return;
        }
        $payout->forceFill(['status' => 'approved', 'error' => null])->save();
        $this->audit->log('partners.payout_approved', $payout, [], ['amount' => $payout->amount_cents], $by);
        if ($payout->method === 'stripe') {
            $this->send($payout);
        }
    }

    public function send(PartnerPayout $payout): void
    {
        $partner = $payout->partner;
        try {
            if ($partner->abn === null || ! $partner->payout_account_ready || $partner->payout_account_id === null) {
                throw new StripeException($partner->abn === null ? 'No ABN yet' : 'Payout account not set up');
            }
            $transfer = $this->stripe->post('/v1/transfers', [
                'amount' => $payout->amount_cents, 'currency' => 'aud', 'destination' => $partner->payout_account_id,
                'description' => Brand::name().' referral commission '.$payout->statement_number, 'metadata' => ['partner_payout_id' => (string) $payout->id],
            ], null, 'soldly-partner-payout-'.$payout->id);
            $this->paid($payout, (string) ($transfer['id'] ?? ''));
        } catch (StripeException $e) {
            $payout->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
            $this->tell($payout, 'failed');
        }
    }

    /** HQ paid a bank-file payout from its own bank. */
    public function markPaid(PartnerPayout $payout, User $by): void
    {
        abort_unless($payout->method === 'bank' && $payout->status === 'approved', 422);
        $this->paid($payout, null);
        $this->audit->log('partners.payout_paid', $payout, [], ['method' => 'bank'], $by);
    }

    /** HQ cancels a payout: its commission goes back to the wallet. */
    public function cancel(PartnerPayout $payout, User $by): void
    {
        abort_unless(in_array($payout->status, ['ready', 'approved', 'failed'], true), 422);
        DB::transaction(function () use ($payout): void {
            PartnerCommission::query()->where('partner_payout_id', $payout->id)->update(['partner_payout_id' => null]);
            $payout->forceFill(['status' => 'cancelled'])->save();
        });
        $this->audit->log('partners.payout_cancelled', $payout, [], [], $by);
    }

    /** An ABA (Cemtex) file of approved bank payouts, for HQ's bank. */
    public function aba(): string
    {
        $bank = (array) $this->store->get('partners.bank', []);
        if (! filled($bank['bsb'] ?? null) || ! filled($bank['account'] ?? null)) {
            throw ValidationException::withMessages(['aba' => 'Add HQ’s bank file details first.']);
        }
        $pad = fn (string $v, int $n) => str_pad(mb_substr($v, 0, $n), $n);
        $num = fn (int $v, int $n) => str_pad((string) $v, $n, '0', STR_PAD_LEFT);
        $bsb = fn (string $v) => substr(preg_replace('/\D/', '', $v) ?? '', 0, 3).'-'.substr(preg_replace('/\D/', '', $v) ?? '', 3, 3);
        $lines = ['0'.str_repeat(' ', 17).'01'.$pad(strtoupper((string) ($bank['bank'] ?? '')), 3).str_repeat(' ', 7).$pad(strtoupper((string) ($bank['user_name'] ?? '')), 26)
            .$num((int) ($bank['user_id'] ?? 0), 6).$pad('REFERRALS', 12).now('Australia/Sydney')->format('dmy').str_repeat(' ', 40)];
        $total = 0;
        $count = 0;
        foreach (PartnerPayout::query()->with('partner')->where('method', 'bank')->where('status', 'approved')->get() as $p) {
            $d = $p->partner->bank_details;
            if ($d === null) {
                continue;
            }
            $total += $p->amount_cents;
            $count++;
            $lines[] = '1'.$bsb($d['bsb']).str_pad(preg_replace('/\D/', '', $d['account']) ?? '', 9, ' ', STR_PAD_LEFT).' 50'.$num($p->amount_cents, 10).$pad(strtoupper($d['name']), 32)
                .$pad((string) $p->statement_number, 18).$bsb((string) $bank['bsb']).str_pad(preg_replace('/\D/', '', (string) $bank['account']) ?? '', 9, ' ', STR_PAD_LEFT).$pad(strtoupper((string) ($bank['account_name'] ?? '')), 16).$num(0, 8);
        }
        $lines[] = '7999-999'.str_repeat(' ', 12).$num($total, 10).$num($total, 10).$num(0, 10).str_repeat(' ', 24).$num($count, 6).str_repeat(' ', 40);

        return implode("\r\n", $lines)."\r\n";
    }

    /** Stripe's onboarding for the partner's payout account (Stripe Express on Soldly's platform). */
    public function onboardingUrl(Partner $partner, string $email, string $returnUrl, string $refreshUrl): string
    {
        if ($partner->payout_account_id === null) {
            $account = $this->stripe->post('/v1/accounts', [
                'type' => 'express', 'country' => 'AU', 'email' => $email, 'business_type' => $partner->kind === 'agency' ? 'company' : 'individual',
                'capabilities' => ['transfers' => ['requested' => 'true']], 'metadata' => ['partner_id' => (string) $partner->id],
            ], null, 'soldly-partner-account-'.$partner->id);
            $partner->forceFill(['payout_account_id' => (string) $account['id'], 'payout_account_ready' => false])->save();
        }
        $link = $this->stripe->post('/v1/account_links', ['account' => $partner->payout_account_id, 'type' => 'account_onboarding', 'return_url' => $returnUrl, 'refresh_url' => $refreshUrl]);

        return (string) $link['url'];
    }

    /** @param  array<string, mixed>  $account  a Stripe account (account.updated, or a refresh) */
    public function accountChanged(array $account): void
    {
        Partner::query()->where('payout_account_id', (string) ($account['id'] ?? ''))->first()
            ?->forceFill(['payout_account_ready' => (bool) ($account['payouts_enabled'] ?? false) && (($account['capabilities']['transfers'] ?? null) === 'active')])->save();
    }

    public function refreshAccount(Partner $partner): void
    {
        if ($partner->payout_account_id !== null) {
            $this->accountChanged($this->stripe->get('/v1/accounts/'.$partner->payout_account_id));
        }
    }

    private function paid(PartnerPayout $payout, ?string $transfer): void
    {
        DB::transaction(function () use ($payout, $transfer): void {
            PartnerCommission::query()->where('partner_payout_id', $payout->id)->update(['status' => 'paid']);
            $payout->forceFill(['status' => 'paid', 'paid_at' => now(), 'transfer_id' => $transfer])->save();
        });
        $this->tell($payout, 'paid');
    }

    /** Emails the partner: the agency's principals for an agency, the person otherwise. */
    private function tell(PartnerPayout $payout, string $what): void
    {
        $partner = $payout->partner;
        $to = $partner->kind === 'agency'
            ? ($partner->agency?->members()->wherePivot('role', AgencyRole::Principal->value)->get() ?? collect())
            : collect([$partner->user])->filter();
        Notification::send($to, new PartnerPayoutNotice($payout, $what));
        if ($what === 'paid') { // socialrealestate.ai tells its own member (Sprint 43.2)
            app(SreReferrers::class)->notify($partner, 'commission.paid', ['amount_cents' => $payout->amount_cents, 'currency' => 'AUD', 'statement' => $payout->statement_number]);
        }
    }
}
