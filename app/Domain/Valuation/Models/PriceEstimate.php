<?php

namespace App\Domain\Valuation\Models;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Confidence;
use App\Domain\Valuation\PropertyType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An estimate shown to someone, kept so the result page has its own address, the cache can
 * answer repeat requests and sign-up can carry the property into a draft listing.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $storefront_id
 * @property int|null $user_id
 * @property int|null $suburb_id
 * @property string $cache_key
 * @property string $address_label
 * @property string|null $address_ref
 * @property string|null $street_address
 * @property PropertyType $property_type
 * @property int|null $bedrooms
 * @property int|null $bathrooms
 * @property int|null $car_spaces
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $low
 * @property int|null $mid
 * @property int|null $high
 * @property Confidence|null $confidence
 * @property bool $is_suburb_median
 * @property string|null $provider
 * @property string|null $source_label
 * @property Carbon|null $source_date
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property-read Suburb|null $suburb
 * @property-read Storefront|null $storefront
 */
class PriceEstimate extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'property_type' => PropertyType::class,
            'confidence' => Confidence::class,
            'is_suburb_median' => 'boolean',
            'low' => 'integer',
            'mid' => 'integer',
            'high' => 'integer',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'car_spaces' => 'integer',
            'source_date' => 'date',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Suburb, $this>
     */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    public function hasEstimate(): bool
    {
        return $this->mid !== null;
    }

    /** Low confidence or no figure: the page offers a price review instead of a firm number. */
    public function needsReview(): bool
    {
        return ! $this->hasEstimate() || $this->confidence === Confidence::Low;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->public_id,
            'address' => $this->address_label,
            'is_street_address' => $this->street_address !== null,
            'suburb' => $this->suburb?->name,
            'state' => $this->suburb?->state,
            'property_type' => $this->property_type->value,
            'property_type_label' => $this->property_type->label(),
            'bedrooms' => $this->bedrooms,
            'bathrooms' => $this->bathrooms,
            'car_spaces' => $this->car_spaces,
            'low' => $this->low,
            'mid' => $this->mid,
            'high' => $this->high,
            'confidence' => $this->confidence?->value,
            'confidence_label' => $this->confidence?->label(),
            'is_suburb_median' => $this->is_suburb_median,
            'source_label' => $this->source_label,
            'source_date' => $this->source_date?->toDateString(),
            'needs_review' => $this->needsReview(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
