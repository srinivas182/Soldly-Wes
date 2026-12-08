<?php

namespace App\Domain\Agency\Models;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Shared\Audit\Auditable;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A person's membership of an agency, with their role there.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property AgencyRole $role
 * @property MembershipStatus $status
 * @property int|null $invited_by
 * @property Carbon|null $joined_at
 */
class AgencyMembership extends Pivot
{
    use Auditable;

    protected $table = 'agency_user';

    public $incrementing = true;

    protected $fillable = ['agency_id', 'user_id', 'role', 'status', 'invited_by', 'joined_at'];

    protected function casts(): array
    {
        return [
            'role' => AgencyRole::class,
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }
}
