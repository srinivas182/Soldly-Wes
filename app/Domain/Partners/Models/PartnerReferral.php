<?php

namespace App\Domain\Partners\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone a partner brought in (Sprint 40): a lead until they sign up, then the agency. The rate and
 * term are locked when it starts.
 *
 * @property int $id
 * @property int $partner_id
 * @property int|null $agency_id
 * @property string|null $lead_name
 * @property string|null $lead_email
 * @property string $source
 * @property float $rate_percent
 * @property int|null $term_months
 * @property Carbon|null $lead_at
 * @property Carbon|null $trial_at
 * @property Carbon|null $converted_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property-read Partner $partner
 * @property-read Agency|null $agency
 */
class PartnerReferral extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_percent' => 'float', 'term_months' => 'integer', 'lead_at' => 'datetime', 'trial_at' => 'datetime', 'converted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** Where it is: lead, trial, active or cancelled. */
    public function stage(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->converted_at !== null => 'active',
            $this->trial_at !== null => 'trial',
            default => 'lead',
        };
    }

    /** Whether a payment on this date still earns commission under the locked term. */
    public function earnsOn(Carbon $paidAt): bool
    {
        return $this->term_months === null || $this->converted_at === null || $paidAt->lt($this->converted_at->copy()->addMonths($this->term_months));
    }
}
