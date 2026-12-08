<?php

namespace App\Domain\Shared\Features;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Switches a feature on or off for one agency, overriding the platform default.
 *
 * @property int $id
 * @property int $feature_id
 * @property int $agency_id
 * @property bool $enabled
 */
class FeatureOverride extends Model
{
    protected $fillable = ['feature_id', 'agency_id', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /**
     * @return BelongsTo<Feature, $this>
     */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
