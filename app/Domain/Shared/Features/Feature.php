<?php

namespace App\Domain\Shared\Features;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A feature that can be switched on for everyone or for selected agencies.
 *
 * @property int $id
 * @property string $key
 * @property string|null $description
 * @property bool $enabled
 */
class Feature extends Model
{
    protected $fillable = ['key', 'description', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /**
     * @return HasMany<FeatureOverride, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(FeatureOverride::class);
    }
}
