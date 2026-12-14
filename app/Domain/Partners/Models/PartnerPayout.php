<?php

namespace App\Domain\Partners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One payout to a partner (Sprint 40.3).
 *
 * @property int $id
 * @property int $partner_id
 * @property string $period
 * @property int $amount_cents
 * @property string $method stripe or bank
 * @property string $status ready, approved, paid, failed, cancelled
 * @property string|null $statement_number
 * @property string|null $transfer_id
 * @property string|null $error
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 * @property-read Partner $partner
 */
class PartnerPayout extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return HasMany<PartnerCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(PartnerCommission::class);
    }
}
