<?php

namespace App\Domain\PropertyCard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An appliance of a Property Card (Sprint 72.3). Price and serial number are encrypted in the database.
 *
 * @property int $id
 * @property string $property_card_id
 * @property int|null $property_card_room_id
 * @property string $name
 * @property string|null $brand
 * @property string|null $model
 * @property string|null $power
 * @property string|null $price
 * @property Carbon|null $bought_on
 * @property Carbon|null $warranty_until
 * @property string|null $serial
 * @property string|null $receipt_file_id
 * @property bool $stays
 * @property string|null $pin_file_id
 * @property float|null $pin_x
 * @property float|null $pin_y
 * @property int|null $added_by_link_id
 * @property Carbon|null $warranty_told_at
 * @property string|null $condition
 * @property string|null $value_low
 * @property string|null $value_high
 * @property string|null $value_reason
 * @property Carbon|null $valued_at
 * @property string|null $photo_file_id
 */
class PropertyCardThing extends Model
{
    /** Sprint 72.7: a change to an appliance counts as a change to the card, for the yearly check. */
    /** @var list<string> */
    protected $touches = ['card'];

    protected $fillable = ['property_card_id', 'property_card_room_id', 'name', 'brand', 'model', 'power', 'price', 'bought_on', 'warranty_until',
        'serial', 'receipt_file_id', 'stays', 'pin_file_id', 'pin_x', 'pin_y', 'added_by_link_id',
        'condition', 'value_low', 'value_high', 'value_reason', 'valued_at', 'photo_file_id']; // Sprint 76.2

    protected function casts(): array
    {
        return ['value_low' => 'encrypted', 'value_high' => 'encrypted', 'value_reason' => 'encrypted', 'valued_at' => 'datetime',
            'price' => 'encrypted', 'serial' => 'encrypted', 'bought_on' => 'date', 'warranty_until' => 'date', 'stays' => 'boolean', 'warranty_told_at' => 'datetime',
            'pin_x' => 'float', 'pin_y' => 'float'];
    }

    /** @return BelongsTo<PropertyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(PropertyCard::class, 'property_card_id');
    }

    /** @return BelongsTo<PropertyCardRoom, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(PropertyCardRoom::class, 'property_card_room_id');
    }
}
