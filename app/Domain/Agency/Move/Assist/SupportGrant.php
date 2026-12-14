<?php

namespace App\Domain\Agency\Move\Assist;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agency's permission for Soldly's team to do its move steps, for 7 days at a time (Sprint 34.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $requested_by
 * @property string $notes
 * @property list<string> $scope
 * @property string $status active, ended or expired
 * @property Carbon $access_until
 * @property int|null $assigned_to
 * @property int $renewals
 * @property int $price_cents
 * @property Carbon|null $more_time_requested_at
 * @property Carbon|null $ended_at
 * @property int|null $ended_by
 * @property Carbon|null $summary_sent_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Agency|null $agency
 * @property-read User|null $assignee
 */
class SupportGrant extends Model
{
    protected $fillable = ['agency_id', 'requested_by', 'notes', 'scope', 'status', 'access_until', 'assigned_to', 'renewals', 'price_cents'];

    protected function casts(): array
    {
        return ['scope' => 'array', 'access_until' => 'datetime', 'more_time_requested_at' => 'datetime', 'ended_at' => 'datetime', 'summary_sent_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === 'active' && $this->access_until->isFuture();
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
