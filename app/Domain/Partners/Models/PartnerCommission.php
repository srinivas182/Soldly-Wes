<?php

namespace App\Domain\Partners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Commission on one paid invoice of a referred agency, or its reversal (Sprint 40.2).
 *
 * @property int $id
 * @property int $partner_id
 * @property int $partner_referral_id
 * @property int|null $agency_id
 * @property string $stripe_invoice_id
 * @property string $kind earned or reversal
 * @property int $base_cents
 * @property float $rate_percent
 * @property int $amount_cents
 * @property string $status pending, available, paid
 * @property Carbon $available_at
 * @property int|null $partner_payout_id
 * @property Carbon $created_at
 * @property-read PartnerReferral $referral
 */
class PartnerCommission extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_percent' => 'float', 'available_at' => 'datetime'];
    }

    /** @return BelongsTo<PartnerReferral, $this> */
    public function referral(): BelongsTo
    {
        return $this->belongsTo(PartnerReferral::class, 'partner_referral_id');
    }
}
