<?php

namespace App\Domain\Sale\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One step on the way to settlement: contract signed, cooling-off ends, finance approved and so on.
 *
 * @property int $id
 * @property int $sale_id
 * @property string $key
 * @property Carbon|null $due_at
 * @property Carbon|null $done_at
 * @property string|null $done_by
 * @property string|null $done_role
 * @property string $source worked_out | conveyancer | agent | seller
 * @property string|null $note
 * @property Carbon|null $reminded_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Sale $sale
 */
class SaleMilestone extends Model
{
    protected $fillable = ['sale_id', 'key', 'due_at', 'done_at', 'done_by', 'done_role', 'source', 'note', 'reminded_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
