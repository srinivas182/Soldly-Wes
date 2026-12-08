<?php

namespace App\Domain\Agency\Models;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\Auditable;
use App\Models\User;
use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A licensed real estate agency on Soldly.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $legal_name
 * @property string|null $abn
 * @property string|null $licence_number
 * @property string|null $licence_state
 * @property string|null $email
 * @property string|null $phone
 * @property AgencyStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Agency extends Model
{
    /** @use HasFactory<AgencyFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'legal_name',
        'abn',
        'licence_number',
        'licence_state',
        'email',
        'phone',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => AgencyStatus::class,
        ];
    }

    protected static function newFactory(): AgencyFactory
    {
        return AgencyFactory::new();
    }

    /**
     * @return HasMany<AgencyMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(AgencyMembership::class);
    }

    /**
     * @return BelongsToMany<User, $this, AgencyMembership>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(AgencyMembership::class)
            ->withPivot(['id', 'role', 'status', 'joined_at'])
            ->wherePivot('status', MembershipStatus::Active->value)
            ->withTimestamps();
    }

    /**
     * @return HasMany<Office, $this>
     */
    public function offices(): HasMany
    {
        return $this->hasMany(Office::class);
    }

    /**
     * @return HasMany<AgentProfile, $this>
     */
    public function agentProfiles(): HasMany
    {
        return $this->hasMany(AgentProfile::class);
    }

    /**
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function isActive(): bool
    {
        return $this->status === AgencyStatus::Active;
    }
}
