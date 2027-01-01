<?php

namespace App\Domain\PropertyCard\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file of a Property Card: encrypted on the private disk, read only through the app by the owner (Sprint 72.1).
 *
 * @property string $id
 * @property string $property_card_id
 * @property int|null $property_card_room_id
 * @property string $kind
 * @property string $disk
 * @property array<string, string> $paths
 * @property int|null $width
 * @property int|null $height
 * @property int $position
 * @property string|null $mime
 * @property int|null $added_by_link_id
 */
class PropertyCardFile extends Model
{
    use HasUlids;

    protected $fillable = ['property_card_id', 'property_card_room_id', 'kind', 'disk', 'paths', 'width', 'height', 'position', 'mime', 'added_by_link_id'];

    protected function casts(): array
    {
        return ['paths' => 'array', 'width' => 'integer', 'height' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<PropertyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(PropertyCard::class, 'property_card_id');
    }
}
