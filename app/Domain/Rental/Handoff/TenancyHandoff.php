<?php

namespace App\Domain\Rental\Handoff;

use App\Domain\Rental\Models\RentalApplication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An approved tenancy sent to the agency's property management software (Sprint 17.4).
 *
 * @property int $id
 * @property int $rental_application_id
 * @property int $agency_id
 * @property string $provider
 * @property string $status queued, sent or failed
 * @property string|null $remote_id
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property int|null $requested_by
 * @property-read RentalApplication $application
 */
class TenancyHandoff extends Model
{
    protected $fillable = ['rental_application_id', 'agency_id', 'provider', 'status', 'remote_id', 'error', 'sent_at', 'requested_by'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** @return BelongsTo<RentalApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(RentalApplication::class, 'rental_application_id');
    }
}
