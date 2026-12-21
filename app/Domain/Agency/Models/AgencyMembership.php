<?php

namespace App\Domain\Agency\Models;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Jobs\SyncBilledAgents;
use App\Domain\Marketing\Models\AgencyPlan;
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
 * @property int|null $agent_plan_id the agent's own plan (Sprint 51.5); null is the agency's plan
 * @property string $paid_by agency or agent (Sprint 51.5)
 */
class AgencyMembership extends Pivot
{
    use Auditable;

    protected $table = 'agency_user';

    public $incrementing = true;

    protected $fillable = ['agency_id', 'user_id', 'role', 'status', 'invited_by', 'joined_at', 'agent_plan_id', 'paid_by'];

    public const PAID_BY_AGENCY = 'agency';

    public const PAID_BY_AGENT = 'agent';

    protected function casts(): array
    {
        return [
            'role' => AgencyRole::class,
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AgencyPlan, $this> */
    public function agentPlan(): BelongsTo
    {
        return $this->belongsTo(AgencyPlan::class, 'agent_plan_id');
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

    /** A member joining, leaving or changing role can change what the agency is billed (Sprint 30.1). */
    protected static function booted(): void
    {
        static::saved(function (self $membership): void {
            if ($membership->wasRecentlyCreated || $membership->wasChanged(['status', 'role'])) {
                SyncBilledAgents::dispatch((int) $membership->agency_id)->afterCommit();
            }
        });
        static::deleted(fn (self $membership) => SyncBilledAgents::dispatch((int) $membership->agency_id)->afterCommit());
    }
}
