<?php

namespace App\Domain\Network;

use App\Domain\Agent\Earnings as AgentEarnings;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Network\Models\Earning;
use App\Domain\Network\Models\Network;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\Models\Referral;
use App\Domain\Network\Notifications\NetworkNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Referral fees and revenue share (Sprint 18.3), worked out when a sale settles. Everything comes
 * from commission on settled sales: nothing is ever paid for signing someone up or out of fees.
 * Commission itself stays in the network's trust account; these are what the network owes.
 */
class RevenueShare
{
    public const MAX_LEVELS = 10;

    public function __construct(private readonly AuditLogger $audit) {}

    /** A deal in a network agency has settled. Safe to run twice. */
    public function dealSettled(PipelineDeal $deal): void
    {
        $network = Network::query()->where('agency_id', $deal->agency_id)->where('enabled', true)->first();
        if ($network === null) {
            return;
        }
        $gross = $deal->commissionCents();
        if ($gross === null || $gross <= 0) {
            Log::info('Network deal settled without a commission figure', ['deal' => $deal->id]);

            return;
        }

        DB::transaction(function () use ($network, $deal, $gross): void {
            $seller = $deal->agent_id !== null ? NetworkMember::query()->where('agency_id', $deal->agency_id)->where('user_id', $deal->agent_id)->latest('id')->first() : null;

            // Referral fees: a share of this commission to whoever referred the client.
            $referrals = Referral::query()->with('referrer')->where('agency_id', $deal->agency_id)->whereIn('status', ['accepted', 'converted'])
                ->where(fn ($q) => $q->where('deal_id', $deal->id)->when($deal->listing_id !== null, fn ($w) => $w->orWhere('listing_id', $deal->listing_id)))->get();
            foreach ($referrals as $referral) {
                $percent = (float) $referral->fee_percent;
                if ($percent > 0) {
                    $this->add($network, $deal, 'referral', 0, $referral->referrer, $referral->referrer->name ?? (string) $referral->referrer_name,
                        $referral->referrer->email ?? $referral->referrer_email, $gross, $percent, $seller, $referral->id);
                }
                $referral->forceFill(['status' => 'converted', 'converted_at' => $referral->converted_at ?? now()])->save();
            }

            // Revenue share: a share of the network's cut, to the agents above the seller, as the network set it.
            $levels = $network->levels();
            if ($seller === null || $levels === [] || $seller->joined_at === null || $seller->joined_at->lt(now()->subMonths($network->recruitment_months))) {
                return;
            }
            $cut = (int) round($gross * (float) $network->network_share_percent / 100);
            $sponsor = $seller->sponsor;
            $seen = [$seller->id];
            foreach (array_slice($levels, 0, self::MAX_LEVELS) as $i => $percent) {
                if ($sponsor === null || in_array($sponsor->id, $seen, true)) {
                    break;
                }
                $seen[] = $sponsor->id;
                if ($sponsor->status === 'active' && $percent > 0) {
                    $this->add($network, $deal, 'recruitment', $i + 1, $sponsor, $sponsor->name, $sponsor->email, $cut, $percent, $seller);
                }
                $sponsor = $sponsor->sponsor;
            }
        });
    }

    /**
     * What typical members earn from revenue share, for the plain disclosure every agent sees.
     *
     * @return array{members: int, median_cents: int, earning_any: int}
     */
    public function disclosure(int $agencyId): array
    {
        $members = NetworkMember::query()->where('agency_id', $agencyId)->where('status', 'active')->where('joined_at', '<=', now()->subYear())->pluck('id');
        $totals = Earning::query()->where('kind', 'recruitment')->where('status', '!=', 'cancelled')->where('earned_at', '>=', now()->subYear())
            ->whereIn('member_id', $members)->groupBy('member_id')->selectRaw('member_id, sum(amount_cents) as total')->pluck('total', 'member_id');
        $all = $members->map(fn (int $id) => (int) ($totals[$id] ?? 0))->sort()->values()->all();

        return [
            'members' => count($all),
            'median_cents' => $all === [] ? 0 : $all[intdiv(count($all), 2)],
            'earning_any' => count(array_filter($all, fn (int $c) => $c > 0)),
        ];
    }

    /** The network cancels an earning, for example when a sale is reversed. */
    public function cancel(Earning $earning, User $by): void
    {
        abort_unless($earning->status === 'pending' && $earning->payout_run_id === null, 422, 'Only unpaid earnings outside a payout run can be cancelled.');
        $earning->forceFill(['status' => 'cancelled'])->save();
        $this->audit->log('network.earning_cancelled', $earning->member?->agency, [], ['earning' => $earning->id], $by);
    }

    private function add(Network $network, PipelineDeal $deal, string $kind, int $level, ?NetworkMember $payee, string $name, ?string $email, int $base, float $percent, ?NetworkMember $source, ?int $referralId = null): void
    {
        $exists = Earning::query()->where('deal_id', $deal->id)->where('kind', $kind)->where('level', $level)
            ->where(fn ($q) => $payee !== null ? $q->where('member_id', $payee->id) : $q->whereNull('member_id')->where('payee_email', $email))->exists();
        if ($exists) {
            return;
        }
        $amount = (int) round($base * $percent / 100);
        if ($kind === 'recruitment' && $network->recruitment_cap_cents !== null && $payee !== null) {
            $sofar = (int) Earning::query()->where('member_id', $payee->id)->where('kind', 'recruitment')->where('status', '!=', 'cancelled')
                ->where('earned_at', '>=', AgentEarnings::financialYearStart())->sum('amount_cents');
            $amount = max(0, min($amount, $network->recruitment_cap_cents - $sofar));
        }
        if ($amount === 0) {
            return;
        }
        $earning = Earning::query()->create([
            'agency_id' => $deal->agency_id, 'kind' => $kind, 'level' => $level, 'member_id' => $payee?->id, 'payee_name' => $name, 'payee_email' => $email,
            'deal_id' => $deal->id, 'listing_id' => $deal->listing_id, 'referral_id' => $referralId, 'source_member_id' => $source?->id,
            'base_cents' => $base, 'percent' => $percent, 'amount_cents' => $amount,
            'gst_cents' => $network->payout_add_gst && $payee !== null && $payee->gst_registered ? (int) round($amount / 10) : 0,
            'status' => 'pending', 'earned_at' => now(),
        ]);
        $this->audit->log('network.earned', $network->agency, [], ['earning' => $earning->id, 'kind' => $kind, 'level' => $level, 'amount' => $amount]);
        $payee?->user?->notify(new NetworkNotice('earned', 'You\'ve earned '.self::money($earning->total()), [
            $kind === 'referral' ? "A sale from your referral has settled. You've earned ".self::money($earning->total()).'.'
                : 'A sale by an agent in your network has settled. Your revenue share is '.self::money($earning->total()).'.',
            'It will be paid in the network\'s next payout run.',
        ], 'Your earnings', url('/agent/referrals')));
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
