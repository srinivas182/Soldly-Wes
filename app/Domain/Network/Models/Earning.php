<?php

namespace App\Domain\Network\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A referral fee or revenue share, earned when a sale settles (Sprint 18.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $kind referral, recruitment
 * @property int $level
 * @property int|null $member_id
 * @property string $payee_name
 * @property string|null $payee_email
 * @property int|null $deal_id
 * @property int|null $listing_id
 * @property int|null $referral_id
 * @property int|null $source_member_id
 * @property int $base_cents
 * @property string $percent
 * @property int $amount_cents
 * @property int $gst_cents
 * @property string $status pending, approved, paid, cancelled
 * @property int|null $payout_run_id
 * @property string|null $transfer_id
 * @property Carbon $earned_at
 * @property Carbon|null $paid_at
 * @property-read NetworkMember|null $member
 * @property-read NetworkMember|null $source
 */
class Earning extends Model
{
    protected $table = 'network_earnings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['earned_at' => 'datetime', 'paid_at' => 'datetime', 'level' => 'integer', 'base_cents' => 'integer', 'amount_cents' => 'integer', 'gst_cents' => 'integer'];
    }

    /** @return BelongsTo<NetworkMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(NetworkMember::class, 'member_id');
    }

    /** @return BelongsTo<NetworkMember, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(NetworkMember::class, 'source_member_id');
    }

    public function total(): int
    {
        return $this->amount_cents + $this->gst_cents;
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'level' => $this->level, 'payee' => $this->payee_name, 'from' => $this->source?->name,
            'base_cents' => $this->base_cents, 'percent' => (float) $this->percent, 'amount_cents' => $this->amount_cents, 'gst_cents' => $this->gst_cents,
            'status' => $this->status, 'earned_at' => $this->earned_at->toIso8601String(), 'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
