<?php

namespace App\Domain\PropertyCard\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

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
 * @property string|null $caption
 * @property string|null $note
 * @property string|null $suggested_room
 * @property bool $shows_label
 * @property string|null $appliance
 * @property Carbon|null $sorted_at
 */
class PropertyCardFile extends Model
{
    use HasUlids;

    protected $fillable = ['property_card_id', 'property_card_room_id', 'kind', 'disk', 'paths', 'width', 'height', 'position', 'mime', 'added_by_link_id',
        'caption', 'note', 'suggested_room', 'shows_label', 'appliance', 'sorted_at']; // Sprint 76.1

    /** A photo dropped in with the others, waiting for the owner to confirm its room (Sprint 76.1). */
    public const UNSORTED = 'unsorted';

    protected function casts(): array
    {
        return ['paths' => 'array', 'width' => 'integer', 'height' => 'integer', 'position' => 'integer',
            'caption' => 'encrypted', 'note' => 'encrypted', 'shows_label' => 'boolean', 'sorted_at' => 'datetime'];
    }

    /** @return BelongsTo<PropertyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(PropertyCard::class, 'property_card_id');
    }
}
