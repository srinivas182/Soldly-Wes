<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One fixed-price task on an agency's Get Help menu. Prices include GST.
 *
 * @property int $id
 * @property int $agency_id
 * @property string $task_type see config('marketplace.tasks')
 * @property int $price_cents
 * @property int|null $minutes
 * @property string|null $includes
 * @property list<array{label: string, price_cents: int}>|null $extras
 * @property bool $active
 * @property-read Agency $agency
 */
class AgencyService extends Model
{
    protected $fillable = ['agency_id', 'task_type', 'price_cents', 'minutes', 'includes', 'extras', 'active'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'minutes' => 'integer', 'extras' => 'array', 'active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function label(): string
    {
        return (string) config("marketplace.tasks.{$this->task_type}.label", $this->task_type);
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
