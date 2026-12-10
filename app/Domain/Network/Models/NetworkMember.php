<?php

namespace App\Domain\Network\Models;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agent's membership of a network, from application to leaving (Sprint 18.1).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property int $membership_type_id
 * @property string $status applied, approved, active, paused, declined, left
 * @property string $name
 * @property string $email
 * @property string|null $mobile
 * @property string $state
 * @property string $licence_basis own, registered
 * @property string $licence_kind
 * @property string $licence_number
 * @property Carbon $licence_expires_at
 * @property Carbon|null $licence_checked_at
 * @property int|null $licence_checked_by
 * @property string|null $licence_check_note
 * @property string $employment contractor, employee
 * @property int|null $supervisor_user_id
 * @property string|null $other_agency
 * @property string|null $abn
 * @property string|null $pi_insurer
 * @property Carbon|null $pi_expires_at
 * @property string|null $token_hash
 * @property int|null $agreement_version
 * @property string|null $agreement_signed_name
 * @property Carbon|null $agreement_signed_at
 * @property string|null $agreement_ip
 * @property string|null $agreement_hash
 * @property string|null $stripe_customer_id
 * @property string|null $stripe_subscription_id
 * @property string|null $stripe_session_id
 * @property string|null $subscription_status
 * @property string|null $paused_reason licence, payment, network
 * @property int|null $licence_reminded_days
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property Carbon|null $applied_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $joined_at
 * @property Carbon|null $paused_at
 * @property Carbon|null $left_at
 * @property Carbon|null $created_at
 * @property-read Agency $agency
 * @property-read User|null $user
 * @property-read MembershipType $type
 * @property-read User|null $supervisor
 */
class NetworkMember extends Model
{
    public const CURRENT = ['active', 'paused'];

    protected $fillable = [
        'agency_id', 'user_id', 'membership_type_id', 'status', 'name', 'email', 'mobile', 'state', 'licence_basis', 'licence_kind', 'licence_number',
        'licence_expires_at', 'employment', 'supervisor_user_id', 'other_agency', 'abn', 'pi_insurer', 'pi_expires_at', 'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'licence_expires_at' => 'date', 'licence_checked_at' => 'datetime', 'pi_expires_at' => 'date', 'agreement_signed_at' => 'datetime',
            'applied_at' => 'datetime', 'approved_at' => 'datetime', 'joined_at' => 'datetime', 'paused_at' => 'datetime', 'left_at' => 'datetime',
            'agreement_version' => 'integer', 'licence_reminded_days' => 'integer',
        ];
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

    /** @return BelongsTo<MembershipType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class, 'membership_type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    /** Whether this member may put listings on the market now. */
    public function canPublish(): bool
    {
        return $this->status === 'active' && $this->type->can_list && $this->licence_expires_at->endOfDay()->isFuture();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'applied' => 'Applied',
            'approved' => 'Approved, finishing joining',
            'active' => 'Active',
            'paused' => match ($this->paused_reason) {
                'licence' => 'Paused: licence expired',
                'payment' => 'Paused: payment overdue',
                default => 'Paused by the network',
            },
            'declined' => 'Declined',
            default => 'Left the network',
        };
    }
}
