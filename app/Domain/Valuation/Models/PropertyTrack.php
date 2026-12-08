<?php

namespace App\Domain\Valuation\Models;

use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\PropertyType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * "Track my property": an owner not ready to sell gets a monthly estimate by email. Starts
 * only after they confirm the email address, and stops with one click.
 *
 * @property int $id
 * @property int|null $storefront_id
 * @property int|null $user_id
 * @property int|null $price_estimate_id
 * @property string $email
 * @property string $address_label
 * @property string|null $address_ref
 * @property int|null $suburb_id
 * @property PropertyType $property_type
 * @property int|null $bedrooms
 * @property int|null $bathrooms
 * @property int|null $car_spaces
 * @property string $token
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $stopped_at
 * @property Carbon|null $next_send_at
 * @property Carbon|null $last_sent_at
 * @property-read Storefront|null $storefront
 * @property-read PriceEstimate|null $estimate
 */
class PropertyTrack extends Model
{
    use Notifiable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'property_type' => PropertyType::class,
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'car_spaces' => 'integer',
            'confirmed_at' => 'datetime',
            'stopped_at' => 'datetime',
            'next_send_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Storefront, $this>
     */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /**
     * @return BelongsTo<PriceEstimate, $this>
     */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(PriceEstimate::class, 'price_estimate_id');
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->stopped_at === null;
    }

    /**
     * @param  Builder<PropertyTrack>  $query
     */
    public function scopeDue(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('stopped_at')->where('next_send_at', '<=', now());
    }

    public function routeNotificationForMail(): string
    {
        return $this->email;
    }
}
