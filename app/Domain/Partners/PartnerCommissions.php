<?php

namespace App\Domain\Partners;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Gst;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerCommission;
use App\Domain\Partners\Models\PartnerReferral;
use App\Domain\Sre\SreReferrers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Commission on each paid monthly fee of a referred agency (Sprint 40.2): the partner's locked rate
 * of what the agency paid before GST, for the locked term (life by default). It waits HQ's holding
 * period, for refunds and chargebacks, then joins the partner's wallet. Refunds reverse it.
 */
class PartnerCommissions
{
    public function __construct(private readonly PartnerSettings $settings) {}

    /** @param  array<string, mixed>  $invoice  the Stripe invoice that was paid */
    public function invoicePaid(Agency $agency, array $invoice): ?PartnerCommission
    {
        $referral = PartnerReferral::query()->with('partner')->where('agency_id', $agency->id)->first();
        $amount = (int) ($invoice['amount_paid'] ?? 0);
        $id = $invoice['id'] ?? null;
        if ($referral === null || $amount <= 0 || ! is_string($id) || $referral->partner->status !== 'active' || ! $this->settings->all()['enabled']) {
            return null;
        }
        $paidAt = is_numeric($invoice['status_transitions']['paid_at'] ?? null) ? Carbon::createFromTimestamp((int) $invoice['status_transitions']['paid_at']) : now();
        if (! $referral->earnsOn($paidAt)) {
            return null; // the term has ended
        }
        $base = $amount - Gst::includedIn($amount, (bool) config('soldly.legal.gst_registered', true));

        $commission = PartnerCommission::query()->firstOrCreate(['partner_referral_id' => $referral->id, 'stripe_invoice_id' => $id, 'kind' => 'earned'], [
            'partner_id' => $referral->partner_id, 'agency_id' => $agency->id, 'base_cents' => $base, 'rate_percent' => $referral->rate_percent,
            'amount_cents' => (int) round($base * $referral->rate_percent / 100), 'status' => 'pending',
            'available_at' => now()->addDays($this->settings->all()['hold_days']),
        ]);
        if ($commission->wasRecentlyCreated) {
            app(SreReferrers::class)->notify($referral->partner, 'commission.earned', ['referral' => $referral->id, 'amount_cents' => $commission->amount_cents, 'currency' => 'AUD', 'available_on' => $commission->available_at->toDateString()]);
        }

        return $commission;
    }

    /** A paid subscription invoice was refunded, in part or in full: the same share of its commission comes back. */
    public function refunded(string $invoiceId, int $charged, int $refunded): void
    {
        foreach (PartnerCommission::query()->where('stripe_invoice_id', $invoiceId)->where('kind', 'earned')->get() as $earned) {
            $back = -(int) round($earned->amount_cents * min(1, $refunded / max(1, $charged)));
            if ($back === 0) {
                continue;
            }
            $reversal = PartnerCommission::query()->where('partner_referral_id', $earned->partner_referral_id)->where('stripe_invoice_id', $invoiceId)->where('kind', 'reversal')->first();
            if ($reversal === null) {
                PartnerCommission::query()->create(['partner_id' => $earned->partner_id, 'partner_referral_id' => $earned->partner_referral_id, 'agency_id' => $earned->agency_id,
                    'stripe_invoice_id' => $invoiceId, 'kind' => 'reversal', 'base_cents' => $earned->base_cents, 'rate_percent' => $earned->rate_percent,
                    'amount_cents' => $back, 'status' => 'available', 'available_at' => now()]);
            } elseif ($reversal->partner_payout_id === null) {
                $reversal->forceFill(['amount_cents' => $back])->save(); // a further refund of the same invoice
            }
        }
    }

    /** Daily: commission past its holding period joins the wallet. */
    public function release(): int
    {
        return PartnerCommission::query()->where('status', 'pending')->where('available_at', '<=', now())->update(['status' => 'available']);
    }

    /** @return array{pending: int, available: int, paid: int, earned: int, this_month: int} */
    public function wallet(Partner $partner): array
    {
        $c = DB::table('partner_commissions')->where('partner_id', $partner->id);

        return [
            'pending' => (int) (clone $c)->where('status', 'pending')->sum('amount_cents'),
            'available' => max(0, (int) (clone $c)->where('status', 'available')->whereNull('partner_payout_id')->sum('amount_cents')),
            'paid' => (int) (clone $c)->where('status', 'paid')->sum('amount_cents'),
            'earned' => (int) (clone $c)->sum('amount_cents'),
            'this_month' => (int) (clone $c)->where('created_at', '>=', now('Australia/Sydney')->startOfMonth()->utc())->sum('amount_cents'),
        ];
    }
}
