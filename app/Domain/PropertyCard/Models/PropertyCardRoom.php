<?php

namespace App\Domain\PropertyCard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One room of a Property Card (Sprint 72.1; sizes and surfaces are filled in from 72.2).
 *
 * @property int $id
 * @property string $property_card_id
 * @property string $kind
 * @property string|null $name
 * @property int $position
 * @property float|null $long_m
 * @property float|null $wide_m
 * @property float|null $ceiling_m
 * @property float|null $area_m2
 * @property string|null $floor
 * @property string|null $walls
 * @property string|null $bench
 * @property list<string>|null $heating
 * @property string|null $window_type
 * @property string|null $window_cover
 * @property string|null $window_size
 * @property bool|null $window_locks
 * @property string|null $ceiling
 * @property string|null $storage
 * @property list<array{name: string, value: string}>|null $extras
 * @property string|null $notes
 * @property array<string, int>|null $helper_fields
 */
class PropertyCardRoom extends Model
{
    /** Sprint 72.7: a change to a room counts as a change to the card, for the yearly check. */
    /** @var list<string> */
    protected $touches = ['card'];

    protected $fillable = ['property_card_id', 'kind', 'name', 'position', 'long_m', 'wide_m', 'ceiling_m', 'area_m2', 'floor', 'walls', 'bench',
        'heating', 'window_type', 'window_cover', 'window_size', 'window_locks', 'ceiling', 'storage', 'extras', 'notes', 'helper_fields'];

    /** What "Copy this room" takes along: size and surfaces, never photos or notes (Sprint 72.2). */
    public const COPIED = ['long_m', 'wide_m', 'ceiling_m', 'area_m2', 'floor', 'walls', 'bench', 'heating', 'window_type', 'window_cover',
        'window_size', 'window_locks', 'ceiling', 'storage', 'extras'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'long_m' => 'float', 'wide_m' => 'float', 'ceiling_m' => 'float', 'area_m2' => 'float',
            'heating' => 'array', 'window_locks' => 'boolean', 'extras' => 'array', 'notes' => 'encrypted', 'helper_fields' => 'array'];
    }

    /** @return BelongsTo<PropertyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(PropertyCard::class, 'property_card_id');
    }

    /** @return HasMany<PropertyCardFile, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(PropertyCardFile::class)->where('kind', 'photo')->orderBy('position');
    }

    public function label(): string
    {
        return $this->name !== null && $this->name !== '' ? $this->name : $this->kind;
    }

    /** Long × wide, or the area typed in. */
    public function area(): ?float
    {
        if ($this->long_m !== null && $this->wide_m !== null) {
            return round($this->long_m * $this->wide_m, 1);
        }

        return $this->area_m2;
    }
}
