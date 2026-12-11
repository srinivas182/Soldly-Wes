<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What SoldSolo owes an agency for a month's Assisted and signboard jobs, after SoldSolo's fee.
 *
 * @property int $id
 * @property int $agency_id
 * @property Carbon $month
 * @property int $jobs
 * @property int $gross_cents
 * @property int $fee_cents
 * @property int $payable_cents
 * @property list<array{task: int, label: string, address: string, done: string, price: int, fee: int}> $lines
 * @property Carbon|null $paid_at
 * @property int|null $paid_by
 * @property-read Agency $agency
 */
class MarketplaceStatement extends Model
{
    protected $fillable = ['agency_id', 'month', 'jobs', 'gross_cents', 'fee_cents', 'payable_cents', 'lines'];

    protected function casts(): array
    {
        return ['month' => 'date', 'lines' => 'array', 'paid_at' => 'datetime', 'jobs' => 'integer', 'gross_cents' => 'integer', 'fee_cents' => 'integer', 'payable_cents' => 'integer'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
