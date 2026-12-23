<?php

namespace App\Domain\Leads\Models;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\AppraisalQr\AppraisalQrCode;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A seller prospect in the agency's pipeline, from first contact to settlement.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $office_id
 * @property int|null $campaign_id the campaign the lead came from (Sprint 12.5)
 * @property int|null $agent_id
 * @property int|null $contact_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string $address
 * @property int|null $suburb_id
 * @property string|null $property_type
 * @property string $source
 * @property string $stage
 * @property int|null $expected_price
 * @property string|null $commission_percent
 * @property string|null $next_action
 * @property Carbon|null $next_action_at
 * @property string|null $lost_reason
 * @property int|null $listing_id
 * @property int|null $price_estimate_id
 * @property int|null $full_service_move_id
 * @property string|null $message
 * @property Carbon|null $first_contacted_at
 * @property Carbon|null $stage_changed_at
 * @property Carbon|null $phone_verified_at the seller confirmed a code sent to this mobile (Sprint 35.6)
 * @property Carbon|null $claim_until first to claim: the agency's rules take over after this (Sprint 29.6)
 * @property Carbon $created_at
 * @property-read User|null $agent
 * @property-read Suburb|null $suburb
 * @property-read Listing|null $listing
 * @property-read Collection<int, PipelineActivity> $activities
 * @property-read Collection<int, Appraisal> $appraisals
 */
class PipelineDeal extends Model
{
    /** The usual next step at each stage; it replaces the previous stage's own default (Sprint 25.1). */
    public const NEXT_STEPS = [
        'new' => 'Call to book an appraisal',
        'appraisal_booked' => 'Prepare comparable sales for the appraisal',
        'appraised' => 'Create and send the proposal',
        'proposal_sent' => 'Follow up the proposal',
        'authority_signed' => 'Finish the listing and book photos',
        'listed' => 'Send the first vendor report',
        'under_offer' => 'Chase the contract and conditions',
        'sold' => 'Keep the settlement on track',
    ];

    public const STAGES = [
        'new' => 'New lead',
        'appraisal_booked' => 'Appraisal booked',
        'appraised' => 'Appraised',
        'proposal_sent' => 'Proposal sent',
        'authority_signed' => 'Authority signed',
        'listed' => 'Listed',
        'under_offer' => 'Under offer',
        'sold' => 'Sold',
        'settled' => 'Settled',
        'lost' => 'Lost',
    ];

    /** Sprint 54.4 (owner, 23 Dec 2026): a contact with a seller prospect is a seller in Contacts, however the prospect was made. */
    protected static function booted(): void
    {
        static::saved(function (PipelineDeal $deal): void {
            if ($deal->contact_id !== null && ($deal->wasRecentlyCreated || $deal->wasChanged('contact_id'))) {
                Contact::query()->withoutGlobalScopes()->whereKey($deal->contact_id)->where('kind', '!=', 'vendor')->update(['kind' => 'vendor']);
            }
        });
    }

    protected $fillable = ['agency_id', 'office_id', 'agent_id', 'contact_id', 'name', 'email', 'phone', 'address', 'suburb_id', 'property_type', 'source', 'stage',
        'expected_price', 'commission_percent', 'next_action', 'next_action_at', 'lost_reason', 'listing_id', 'price_estimate_id', 'full_service_move_id', 'message'];

    protected function casts(): array
    {
        return ['expected_price' => 'integer', 'next_action_at' => 'datetime', 'first_contacted_at' => 'datetime', 'stage_changed_at' => 'datetime', 'claim_until' => 'datetime', 'phone_verified_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<AppraisalQrCode, $this> */
    public function appraisalQr(): BelongsTo
    {
        return $this->belongsTo(AppraisalQrCode::class, 'appraisal_qr_id');
    }

    /** Where the lead came from, with the Appraisal QR that brought it in (Sprint 54.1): "Appraisal request · QR: Wren Street signboard". */
    public function sourceLabel(): string
    {
        $label = LeadContext::SOURCES[$this->source] ?? ucfirst(str_replace('_', ' ', (string) $this->source));

        return $this->appraisal_qr_id !== null && $this->appraisalQr !== null ? $label.' · QR: '.$this->appraisalQr->label : $label;
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return BelongsTo<Suburb, $this> */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return HasMany<PipelineActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(PipelineActivity::class)->latest('happened_at')->latest('id');
    }

    /** @return HasMany<Appraisal, $this> */
    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class)->orderBy('starts_at');
    }

    /** Commission if it sells at the expected price (cents), or null when either is unknown. */
    public function commissionCents(): ?int
    {
        return $this->expected_price !== null && $this->commission_percent !== null ? (int) round($this->expected_price * 100 * (float) $this->commission_percent / 100) : null;
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage] ?? $this->stage;
    }
}
