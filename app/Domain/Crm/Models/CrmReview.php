<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something a person decides: an uncertain match, or a record deleted on one side.
 *
 * @property int $id
 * @property int $crm_connection_id
 * @property string $kind
 * @property string $record_type
 * @property string|null $remote_id
 * @property int|null $local_id
 * @property string|null $side
 * @property array<string, mixed>|null $remote_values
 * @property string $summary
 * @property string|null $outcome
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
class CrmReview extends Model
{
    protected $fillable = ['crm_connection_id', 'kind', 'record_type', 'remote_id', 'local_id', 'side', 'remote_values', 'summary', 'outcome', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['remote_values' => 'array', 'resolved_at' => 'datetime'];
    }
}
