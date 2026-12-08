<?php

namespace App\Domain\Valuation\Models;

use App\Domain\Geo\Models\Suburb;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Median sale price for a suburb and property type, from published open data.
 *
 * @property int $id
 * @property int $suburb_id
 * @property string $property_type
 * @property int $median_price
 * @property int|null $sales_count
 * @property Carbon $period_end
 * @property string $source
 * @property string|null $source_url
 */
class SuburbMedian extends Model
{
    protected $fillable = ['suburb_id', 'property_type', 'median_price', 'sales_count', 'period_end', 'source', 'source_url'];

    protected function casts(): array
    {
        return [
            'median_price' => 'integer',
            'sales_count' => 'integer',
            'period_end' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Suburb, $this>
     */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }
}
