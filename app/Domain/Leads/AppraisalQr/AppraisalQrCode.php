<?php

namespace App\Domain\Leads\AppraisalQr;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An Appraisal QR (Sprint 45.1): an agent's or agency's QR for one place it is used.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property string $label
 * @property string $code
 * @property int $scans
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property-read Agency $agency
 * @property-read User|null $user
 */
class AppraisalQrCode extends Model
{
    protected $table = 'appraisal_qrs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
