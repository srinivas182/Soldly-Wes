<?php

namespace App\Domain\Partners;

use App\Domain\Billing\Gst;
use App\Domain\Partners\Models\PartnerCommission;
use App\Domain\Partners\Models\PartnerPayout;

/**
 * A payout statement (Sprint 40.3). For a partner registered for GST it is a recipient-created tax
 * invoice: Soldly issues it for the partner's supply, with the GST included in the commission.
 */
class PartnerStatement
{
    /** @return array<string, mixed> */
    public static function for(PartnerPayout $payout): array
    {
        $partner = $payout->partner;
        $abn = config('soldly.legal.abn');

        return [
            'number' => $payout->statement_number,
            'date' => ($payout->paid_at ?? $payout->created_at)->copy()->setTimezone('Australia/Sydney')->format('j F Y'),
            'status' => $payout->status,
            'rcti' => $partner->gst_registered,
            'recipient' => ['name' => (string) config('soldly.legal.entity_name'), 'abn' => is_string($abn) ? $abn : null],
            'supplier' => ['name' => $partner->displayName(), 'abn' => $partner->abn],
            'lines' => $payout->commissions()->with('referral.agency')->orderBy('id')->get()->map(fn (PartnerCommission $c) => [
                'agency' => $c->referral->agency->name ?? 'Agency', 'kind' => $c->kind, 'date' => $c->created_at->copy()->setTimezone('Australia/Sydney')->format('j M Y'),
                'base_cents' => $c->base_cents, 'rate' => $c->rate_percent, 'amount_cents' => $c->amount_cents,
            ])->values()->all(),
            'total_cents' => $payout->amount_cents,
            'gst_cents' => $partner->gst_registered ? Gst::includedIn($payout->amount_cents) : 0,
        ];
    }
}
