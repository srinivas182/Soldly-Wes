<?php

namespace App\Domain\Geo\Models;

use App\Domain\Geo\Location;
use Database\Factories\SuburbFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * An Australian suburb or locality with its postcode.
 *
 * @property int $id
 * @property string $name
 * @property string $postcode
 * @property string $state
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string $slug
 */
class Suburb extends Model
{
    /** @use HasFactory<SuburbFactory> */
    use HasFactory;

    public const STATES = ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'];

    protected $fillable = ['name', 'postcode', 'state', 'latitude', 'longitude', 'slug'];

    protected static function booted(): void
    {
        static::saving(function (Suburb $suburb): void {
            $suburb->state = strtoupper($suburb->state);
            $suburb->slug = Str::slug("{$suburb->name}-{$suburb->state}-{$suburb->postcode}");
        });

        static::saved(function (Suburb $suburb): void {
            if ($suburb->wasRecentlyCreated || $suburb->wasChanged(['latitude', 'longitude'])) {
                Location::sync($suburb->getTable(), $suburb->id, $suburb->latitude, $suburb->longitude);
            }
        });
    }

    protected static function newFactory(): SuburbFactory
    {
        return SuburbFactory::new();
    }

    /** "Seaview QLD 4000" */
    public function label(): string
    {
        return "{$this->name} {$this->state} {$this->postcode}";
    }
}
