<?php

namespace App\Models;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Storefront\Models\Storefront;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * One SoldSolo account. The same person can sell, buy and belong to agencies.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $stripe_customer_id Stripe customer for saved cards (Sprint 48.1)
 * @property PlatformRole|null $platform_role
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_used_step
 * @property Carbon|null $last_login_at
 * @property Carbon|null $whats_new_read_at
 * @property Carbon|null $founding_contributor_at
 * @property string|null $mcs_ref
 * @property Carbon|null $mcs_opted_out_at
 * @property int|null $storefront_id Storefront the account signed up on
 * @property string|null $signed_up_as seller or buyer, chosen at sign-up on a storefront (Sprint 70.7)
 * @property string|null $google_id
 * @property Carbon|null $listing_reminder_sent_at
 * @property Carbon|null $signed_out_everywhere_at sessions that began before this were ended (Sprint 62.2)
 * @property list<string>|null $tours_seen guided tours finished or skipped (Sprint 14.7)
 * @property array<string, bool>|null $push_preferences phone notification kinds on or off (Sprint 15B.2)
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_used_step',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'whats_new_read_at' => 'datetime',
            'founding_contributor_at' => 'datetime',
            'mcs_opted_out_at' => 'datetime',
            'password' => 'hashed',
            'platform_role' => PlatformRole::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'push_preferences' => 'array',
            'two_factor_last_used_step' => 'integer',
            'last_login_at' => 'datetime',
            'tours_seen' => 'array',
            'listing_reminder_sent_at' => 'datetime',
            'signed_out_everywhere_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['last_login_at', 'two_factor_last_used_step'];
    }

    /**
     * @return HasMany<AgencyMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(AgencyMembership::class);
    }

    /**
     * Agencies this person is an active member of.
     *
     * @return BelongsToMany<Agency, $this, AgencyMembership>
     */
    public function agencies(): BelongsToMany
    {
        return $this->belongsToMany(Agency::class)
            ->using(AgencyMembership::class)
            ->withPivot(['id', 'role', 'status', 'joined_at'])
            ->wherePivot('status', MembershipStatus::Active->value)
            ->withTimestamps();
    }

    public function activeMembershipFor(Agency|int $agency): ?AgencyMembership
    {
        $agencyId = $agency instanceof Agency ? $agency->id : $agency;

        return $this->memberships()
            ->where('agency_id', $agencyId)
            ->where('status', MembershipStatus::Active->value)
            ->first();
    }

    public function roleIn(Agency|int $agency): ?AgencyRole
    {
        return $this->activeMembershipFor($agency)?->role;
    }

    public function isSuperAdmin(): bool
    {
        return $this->platform_role === PlatformRole::SuperAdmin;
    }

    /** Super admins and support staff. */
    public function isPlatformStaff(): bool
    {
        return $this->platform_role !== null;
    }

    /**
     * The storefront this account signed up on.
     *
     * @return BelongsTo<Storefront, $this>
     */
    public function signupStorefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
