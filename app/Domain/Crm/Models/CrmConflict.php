<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Both sides changed the same field: the newest change was kept, the other value is here.
 *
 * @property int $id
 * @property int $crm_connection_id
 * @property int $crm_link_id
 * @property string $field
 * @property string|null $local_value
 * @property string|null $remote_value
 * @property string $kept
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
class CrmConflict extends Model
{
    protected $fillable = ['crm_connection_id', 'crm_link_id', 'field', 'local_value', 'remote_value', 'kept', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<CrmLink, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(CrmLink::class, 'crm_link_id');
    }
}
