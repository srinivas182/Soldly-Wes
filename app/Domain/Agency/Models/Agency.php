<?php

namespace App\Domain\Agency\Models;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\Auditable;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A licensed real estate agency on SoldSolo.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $legal_name
 * @property string|null $abn
 * @property string $agents_pay who pays for agents who join: agency or agent (Sprint 53.6)
 * @property string|null $licence_number
 * @property string|null $licence_state
 * @property string|null $email
 * @property string|null $phone
 * @property AgencyStatus $status
 * @property bool $gst_registered
 * @property bool $is_sandbox a developer's sandbox agency (Sprint 13.1)
 * @property Carbon|null $abn_verified_at
 * @property Carbon|null $licence_verified_at
 * @property Carbon|null $move_question_answered_at
 * @property int|null $licence_verified_by
 * @property string|null $stripe_customer_id
 * @property int $response_target_minutes
 * @property bool $assistant_enabled
 * @property array<string, mixed>|null $pipeline_next_steps the agency's own next step per pipeline stage (Sprint 50.6)
 * @property bool $private_selling_enabled whether the agency offers private-selling packages (Sprint 30.2)
 * @property string|null $sre_default_package SRE package ordered for new listings (Sprint 31.2)
 * @property Carbon|null $sre_feed_off_at the SRE feed stops at the next billing date (Sprint 31.4)
 * @property bool $sre_feed whether the agency pays for its listings to go to socialrealestate.ai (Sprint 30.1)
 * @property string|null $offer_require_id accept or offer: verified buyer ID by default on new listings
 * @property string $appraisal_sharing rules, claim or named: appraisal requests sent to the agency (Sprint 29.6)
 * @property int|null $appraisal_agent_id the named agent when appraisal_sharing is named
 * @property-read AgencySubscription|null $subscription
 * @property-read Storefront|null $storefront
 * @property string $contact_sharing
 * @property string $agent_site_lock
 * @property bool $agent_site_approval
 * @property bool $recognition_on 15-day recognition (Sprint 42.7)
 * @property bool $coach_on the daily coach for the team (Sprint 42.6)
 * @property bool $academy_own_courses HQ lets the agency add its own Academy courses (Sprint 41.4)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $seller_manages_inspections sellers may manage inspection times on new listings (Sprint 47.1)
 */
class Agency extends Model
{
    /** @use HasFactory<AgencyFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'seller_manages_inspections',
        'slug',
        'legal_name',
        'abn',
        'licence_number',
        'licence_state',
        'email',
        'phone',
        'status',
        'gst_registered',
        'abn_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_sandbox' => 'boolean',
            'status' => AgencyStatus::class,
            'gst_registered' => 'boolean',
            'assistant_enabled' => 'boolean',
            'seller_manages_inspections' => 'boolean',
            'agent_site_approval' => 'boolean',
            'academy_own_courses' => 'boolean',
            'coach_on' => 'boolean',
            'recognition_on' => 'boolean',
            'sre_feed' => 'boolean',
            'sre_feed_off_at' => 'datetime',
            'private_selling_enabled' => 'boolean',
            'pipeline_next_steps' => 'array',
            'abn_verified_at' => 'datetime',
            'licence_verified_at' => 'datetime',
            'move_question_answered_at' => 'datetime',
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

    /**
     * @return HasOne<AgencySubscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(AgencySubscription::class);
    }

    /**
     * The agency's own branded private-sale storefront.
     *
     * @return HasOne<Storefront, $this>
     */
    public function storefront(): HasOne
    {
        return $this->hasOne(Storefront::class);
    }

    /**
     * @return HasMany<AgencyInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(AgencyInvitation::class);
    }

    /**
     * Active principals: who billing and verification emails go to.
     *
     * @return Collection<int, User>
     */
    public function principals(): Collection
    {
        return $this->members()->wherePivot('role', AgencyRole::Principal->value)->get();
    }

    /** A licensed agent trading on their own, on a solo plan (Sprint 69.2): one person, no team or offices. */
    public function isSolo(): bool
    {
        return $this->subscription?->plan?->isSolo() === true;
    }

    public function isLicenceVerified(): bool
    {
        return $this->licence_verified_at !== null;
    }

    /** Listings go to the portals only once the SoldSolo team has checked the licence. */
    public function canPublishToPortals(): bool
    {
        return $this->isLicenceVerified() && $this->status !== AgencyStatus::Suspended;
    }

    /** New listings wait while the subscription is paused or cancelled. Agencies without a subscription (set up by SoldSolo) are not limited. */
    public function canStartNewListings(): bool
    {
        return $this->subscription === null || $this->subscription->allowsNewListings();
    }
}
