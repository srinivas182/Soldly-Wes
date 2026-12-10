<?php

namespace App\Domain\Network\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A batch of earnings paid together (Sprint 18.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property string $status draft, approved, funded, paid, cancelled
 * @property string $method stripe, aba
 * @property int $total_cents
 * @property int $count
 * @property string|null $stripe_session_id
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $funded_at
 * @property Carbon|null $paid_at
 * @property string|null $error
 * @property Carbon $created_at
 * @property-read Agency $agency
 */
class PayoutRun extends Model
{
    protected $table = 'network_payout_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'funded_at' => 'datetime', 'paid_at' => 'datetime', 'total_cents' => 'integer', 'count' => 'integer'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return HasMany<Earning, $this> */
    public function earnings(): HasMany
    {
        return $this->hasMany(Earning::class, 'payout_run_id');
    }
}
