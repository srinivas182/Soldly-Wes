<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of the sync log (kept 12 months).
 *
 * @property int $id
 * @property int $crm_connection_id
 * @property string $direction
 * @property string $record_type
 * @property int|null $local_id
 * @property string|null $remote_id
 * @property string|null $label
 * @property array<string, mixed>|null $fields
 * @property string $result
 * @property string|null $message
 * @property string|null $fix_url
 * @property int $attempts
 * @property array<string, mixed>|null $retry
 * @property Carbon $created_at
 */
class CrmChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['crm_connection_id', 'direction', 'record_type', 'local_id', 'remote_id', 'label', 'fields', 'result', 'message', 'fix_url', 'attempts', 'retry'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'retry' => 'array', 'created_at' => 'datetime'];
    }
}
