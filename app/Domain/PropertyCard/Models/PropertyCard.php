<?php

namespace App\Domain\PropertyCard\Models;

use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The owner's own record of their home (Sprint 72.1). Only the owner opens it: staff and HQ get "not found".
 *
 * @property string $id
 * @property int|null $owner_id null while an agent holds the card (Sprint 72.8)
 * @property int|null $agent_id
 * @property int|null $agency_id
 * @property int|null $pipeline_deal_id
 * @property string|null $invite_name
 * @property string|null $invite_email
 * @property Carbon|null $owner_said_yes_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $claimed_at
 * @property Carbon|null $sre_agreed_at Sprint 72.9
 * @property string|null $sre_status sending, sent or failed
 * @property string|null $sre_problem closed or refused
 * @property int|null $sre_card_id
 * @property string|null $sre_link encrypted
 * @property Carbon|null $sre_link_ends_at
 * @property int|null $sre_photos
 * @property Carbon|null $sre_sent_at
 * @property int|null $listing_id
 * @property string $category
 * @property string $property_type
 * @property string|null $unit_number
 * @property string|null $street_number
 * @property string $street_name
 * @property string $suburb
 * @property string $state
 * @property string $postcode
 * @property int|null $beds
 * @property int|null $baths
 * @property int|null $cars
 * @property float|null $land_m2
 * @property float|null $house_m2
 * @property string|null $front_file_id
 * @property list<string>|null $features
 * @property string|null $hot_water
 * @property list<string>|null $power
 * @property string|null $plan
 * @property Carbon|null $check_told_at
 */
class PropertyCard extends Model
{
    use HasUlids;

    protected $fillable = ['owner_id', 'agent_id', 'agency_id', 'pipeline_deal_id', 'invite_name', 'invite_email', 'owner_said_yes_at', 'sent_at', 'claimed_at', 'listing_id', 'category', 'property_type', 'unit_number', 'street_number', 'street_name',
        'suburb', 'state', 'postcode', 'beds', 'baths', 'cars', 'land_m2', 'house_m2', 'front_file_id',
        'features', 'hot_water', 'power', 'plan'];

    protected function casts(): array
    {
        return ['beds' => 'integer', 'baths' => 'integer', 'cars' => 'integer', 'land_m2' => 'float', 'house_m2' => 'float',
            'features' => 'array', 'power' => 'array', 'check_told_at' => 'datetime',
            'owner_said_yes_at' => 'datetime', 'sent_at' => 'datetime', 'claimed_at' => 'datetime',
            'sre_agreed_at' => 'datetime', 'sre_link_ends_at' => 'datetime', 'sre_sent_at' => 'datetime', 'sre_photos' => 'integer', 'sre_card_id' => 'integer'];
    }

    /**
     * Sprint 72.8: the agent who started the card at an appraisal; after the owner says yes, shown only as "Your agent".
     *
     * @return BelongsTo<User, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** Sprint 72.8: started by an agent and not yet taken by its owner. */
    public function heldByAgent(): bool
    {
        return $this->owner_id === null && $this->claimed_at === null;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScopes();
    }

    /** @return HasMany<PropertyCardRoom, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(PropertyCardRoom::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<PropertyCardThing, $this> */
    public function things(): HasMany
    {
        return $this->hasMany(PropertyCardThing::class)->orderBy('id');
    }

    /** @return HasMany<PropertyCardLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(PropertyCardLink::class)->latest('id');
    }

    /** @return HasMany<PropertyCardFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(PropertyCardFile::class);
    }

    /** "5/12 Example Street, Lara VIC 3212". */
    public function address(): string
    {
        $street = trim(($this->unit_number !== null && $this->unit_number !== '' ? $this->unit_number.'/' : '').($this->street_number ?? '').' '.$this->street_name);

        return $street.', '.$this->suburb.' '.$this->state.' '.$this->postcode;
    }

    /** "21 Jacaranda Avenue, Bayview". */
    public function shortAddress(): string
    {
        return trim(explode(',', $this->address())[0]).', '.$this->suburb;
    }
}
