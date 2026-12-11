<?php

namespace App\Domain\Network;

use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Billing\Stripe\StripeException;
use App\Domain\Network\Models\Earning;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\PayoutRun;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Paying referral fees and revenue share (Sprint 18.3). SoldSolo makes payout runs on each network's
 * schedule; the network approves (unless it chose automatic), pays the run total by card, and SoldSolo
 * sends each agent's share to their Stripe account. Networks that pay from their bank download an
 * ABA file instead.
 */
class Payouts
{
    public function __construct(private readonly StripeClient $stripe, private readonly AuditLogger $audit) {}

    /** Daily: a run for each network whose payout day it is. */
    public function due(): int
    {
        $made = 0;
        $today = now('Australia/Sydney');
        Network::query()->where('enabled', true)->with('agency')->each(function (Network $network) use ($today, &$made): void {
            $due = $network->payout_frequency === 'weekly' ? $today->isMonday() : $today->day === 1;
            if ($due && $this->make($network, 'stripe') !== null) {
                $made++;
            }
        });

        return $made;
    }

    /** A run of everything unpaid, for payees owed at least the network's minimum who can be paid this way. */
    public function make(Network $network, string $method, ?User $by = null): ?PayoutRun
    {
        $earnings = Earning::query()->with('member')->where('agency_id', $network->agency_id)->where('status', 'pending')->whereNull('payout_run_id')->whereNotNull('member_id')->get()
            ->filter(fn (Earning $e) => $e->member !== null && ($method === 'aba' ? $e->member->bank_details !== null : $e->member->payout_account_ready));
        $payable = $earnings->groupBy('member_id')->filter(fn (Collection $g) => $g->sum(fn (Earning $e) => $e->total()) >= $network->payout_min_cents)->flatten();
        if ($payable->isEmpty()) {
            return null;
        }
        $run = DB::transaction(function () use ($network, $method, $payable, $by): PayoutRun {
            $run = PayoutRun::query()->create(['agency_id' => $network->agency_id, 'method' => $method, 'status' => $network->payout_mode === 'auto' ? 'approved' : 'draft',
                'total_cents' => (int) $payable->sum(fn (Earning $e) => $e->total()), 'count' => $payable->count(), 'approved_at' => $network->payout_mode === 'auto' ? now() : null]);
            Earning::query()->whereIn('id', $payable->pluck('id'))->update(['payout_run_id' => $run->id]);
            $this->audit->log('network.payout_run', $network->agency, [], ['run' => $run->id, 'total' => $run->total_cents], $by);

            return $run;
        });
        Notification::send($network->agency->principals(), new NetworkNotice('payout_run', 'Payout run ready: '.RevenueShare::money($run->total_cents), [
            "{$run->count} referral fees and revenue shares, ".RevenueShare::money($run->total_cents).' in total.',
            $run->status === 'draft' ? 'Check and approve it, then pay it.' : 'Pay it, and each agent gets their share.',
        ], 'See the payout run', url('/agency/network/earnings')));

        return $run;
    }

    public function approve(PayoutRun $run, User $by): void
    {
        abort_unless($run->status === 'draft', 422);
        $run->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
        $this->audit->log('network.payout_approved', $run->agency, [], ['run' => $run->id], $by);
    }

    /** The network pays the run total to SoldSolo by card; the transfers follow straight away. */
    public function fundUrl(PayoutRun $run, string $successUrl, string $cancelUrl): string
    {
        abort_unless($run->status === 'approved' && $run->method === 'stripe', 422);
        $session = $this->stripe->post('/v1/checkout/sessions', [
            'mode' => 'payment', 'client_reference_id' => 'payout-run-'.$run->id,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => $run->total_cents, 'product_data' => ['name' => 'Payout run '.$run->id.': referral fees and revenue share']]]],
            'payment_intent_data' => ['transfer_group' => 'payout-run-'.$run->id],
            'metadata' => ['network_payout_run_id' => (string) $run->id], 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
        ], null, 'soldly-payout-run-'.$run->id);
        $run->forceFill(['stripe_session_id' => (string) $session['id']])->save();

        return (string) $session['url'];
    }

    /** Back from paying, or the webhook: once the money is in, pay each agent. */
    public function confirm(PayoutRun $run): void
    {
        if ($run->status !== 'approved' || $run->stripe_session_id === null) {
            return;
        }
        $this->funded($this->stripe->get('/v1/checkout/sessions/'.$run->stripe_session_id));
    }

    /** @param  array<string, mixed>  $session */
    public function funded(array $session): void
    {
        $id = $session['metadata']['network_payout_run_id'] ?? null;
        $run = is_numeric($id) ? PayoutRun::query()->find((int) $id) : null;
        if ($run === null || $run->status !== 'approved' || ($session['payment_status'] ?? null) !== 'paid' || ($session['id'] ?? null) !== $run->stripe_session_id) {
            return;
        }
        $run->forceFill(['status' => 'funded', 'funded_at' => now()])->save();
        $this->pay($run);
    }

    /** One Stripe transfer per agent. Agents whose transfer fails go back into the next run. */
    public function pay(PayoutRun $run): void
    {
        $errors = [];
        foreach ($run->earnings()->with('member.user')->get()->groupBy('member_id') as $earnings) {
            /** @var Collection<int, Earning> $earnings */
            $member = $earnings->first()?->member;
            if ($member === null || $earnings->every(fn (Earning $e) => $e->status === 'paid')) {
                continue;
            }
            $total = (int) $earnings->sum(fn (Earning $e) => $e->total());
            try {
                if (! $member->payout_account_ready || $member->payout_account_id === null) {
                    throw new StripeException('Payout account not set up');
                }
                $transfer = $this->stripe->post('/v1/transfers', [
                    'amount' => $total, 'currency' => 'aud', 'destination' => $member->payout_account_id, 'transfer_group' => 'payout-run-'.$run->id,
                    'description' => $run->agency->name.' referral fees and revenue share', 'metadata' => ['payout_run_id' => (string) $run->id, 'network_member_id' => (string) $member->id],
                ], null, 'soldly-payout-'.$run->id.'-'.$member->id);
                Earning::query()->whereIn('id', $earnings->pluck('id'))->update(['status' => 'paid', 'paid_at' => now(), 'transfer_id' => (string) $transfer['id']]);
                $member->user?->notify(new NetworkNotice('paid', 'You\'ve been paid '.RevenueShare::money($total), [
                    RevenueShare::money($total).' from '.$run->agency->name.' is on its way to your bank through Stripe.',
                ], 'Your earnings', url('/agent/referrals')));
            } catch (StripeException $e) {
                Earning::query()->whereIn('id', $earnings->pluck('id'))->update(['payout_run_id' => null]); // next run
                $errors[] = $member->name.': '.$e->getMessage();
            }
        }
        $paid = (int) $run->earnings()->where('status', 'paid')->get()->sum(fn (Earning $e) => $e->total());
        $run->forceFill(['status' => 'paid', 'paid_at' => now(), 'total_cents' => $paid, 'count' => $run->earnings()->count(), 'error' => $errors === [] ? null : Str::limit(implode('; ', $errors), 400, '')])->save();
        $this->audit->log('network.payout_paid', $run->agency, [], ['run' => $run->id, 'paid' => $paid, 'errors' => count($errors)]);
    }

    /** An ABA (Cemtex) file for the network's bank, for runs paid from its own account. */
    public function aba(PayoutRun $run): string
    {
        abort_unless($run->method === 'aba' && in_array($run->status, ['approved', 'paid'], true), 422);
        $network = Network::query()->where('agency_id', $run->agency_id)->firstOrFail();
        $bank = $network->aba;
        if ($bank === null) {
            throw ValidationException::withMessages(['aba' => 'Add your bank file details first.']);
        }
        $pad = fn (string $v, int $n) => str_pad(mb_substr($v, 0, $n), $n);
        $num = fn (int $v, int $n) => str_pad((string) $v, $n, '0', STR_PAD_LEFT);
        $bsb = fn (string $v) => substr(preg_replace('/\D/', '', $v) ?? '', 0, 3).'-'.substr(preg_replace('/\D/', '', $v) ?? '', 3, 3);
        $lines = ['0'.str_repeat(' ', 17).'01'.$pad(strtoupper($bank['bank']), 3).str_repeat(' ', 7).$pad(strtoupper($bank['user_name']), 26).$num((int) $bank['user_id'], 6)
            .$pad('REFERRALS', 12).now('Australia/Sydney')->format('dmy').str_repeat(' ', 40)];
        $total = 0;
        $count = 0;
        foreach ($run->earnings()->with('member')->get()->groupBy('member_id') as $earnings) {
            $member = $earnings->first()?->member;
            $details = $member?->bank_details;
            if ($details === null) {
                continue;
            }
            $amount = (int) $earnings->sum(fn (Earning $e) => $e->total());
            $total += $amount;
            $count++;
            $lines[] = '1'.$bsb($details['bsb']).str_pad(preg_replace('/\D/', '', $details['account']) ?? '', 9, ' ', STR_PAD_LEFT).' 50'.$num($amount, 10).$pad(strtoupper($details['name']), 32)
                .$pad('RUN '.$run->id, 18).$bsb($bank['bsb']).str_pad(preg_replace('/\D/', '', $bank['account']) ?? '', 9, ' ', STR_PAD_LEFT).$pad(strtoupper($bank['account_name']), 16).$num(0, 8);
        }
        $lines[] = '7999-999'.str_repeat(' ', 12).$num($total, 10).$num($total, 10).$num(0, 10).str_repeat(' ', 24).$num($count, 6).str_repeat(' ', 40);

        return implode("\r\n", $lines)."\r\n";
    }

    /** The network has paid an ABA run from its bank. */
    public function markPaid(PayoutRun $run, User $by): void
    {
        abort_unless($run->method === 'aba' && $run->status === 'approved', 422);
        DB::transaction(function () use ($run): void {
            $run->earnings()->update(['status' => 'paid', 'paid_at' => now()]);
            $run->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        });
        $this->audit->log('network.payout_paid', $run->agency, [], ['run' => $run->id, 'method' => 'aba'], $by);
    }

    public function cancel(PayoutRun $run, User $by): void
    {
        abort_unless(in_array($run->status, ['draft', 'approved'], true), 422);
        DB::transaction(function () use ($run): void {
            $run->earnings()->update(['payout_run_id' => null]);
            $run->forceFill(['status' => 'cancelled'])->save();
        });
        $this->audit->log('network.payout_cancelled', $run->agency, [], ['run' => $run->id], $by);
    }

    /** Stripe's onboarding for the agent's payout account (Stripe Express, on SoldSolo's platform). */
    public function onboardingUrl(NetworkMember $member, string $returnUrl, string $refreshUrl): string
    {
        if ($member->payout_account_id === null) {
            $account = $this->stripe->post('/v1/accounts', [
                'type' => 'express', 'country' => 'AU', 'email' => $member->email, 'business_type' => 'individual',
                'capabilities' => ['transfers' => ['requested' => 'true']], 'metadata' => ['network_member_id' => (string) $member->id],
            ], null, 'soldly-payout-account-'.$member->id);
            $member->forceFill(['payout_account_id' => (string) $account['id'], 'payout_account_ready' => false])->save();
        }
        $link = $this->stripe->post('/v1/account_links', ['account' => $member->payout_account_id, 'type' => 'account_onboarding', 'return_url' => $returnUrl, 'refresh_url' => $refreshUrl]);

        return (string) $link['url'];
    }

    /** @param  array<string, mixed>  $account  a Stripe account object (account.updated or a refresh) */
    public function accountChanged(array $account): void
    {
        $member = NetworkMember::query()->where('payout_account_id', (string) ($account['id'] ?? ''))->first();
        $member?->forceFill(['payout_account_ready' => (bool) ($account['payouts_enabled'] ?? false) && (($account['capabilities']['transfers'] ?? null) === 'active')])->save();
    }

    public function refreshAccount(NetworkMember $member): void
    {
        if ($member->payout_account_id !== null) {
            $this->accountChanged($this->stripe->get('/v1/accounts/'.$member->payout_account_id));
        }
    }
}
