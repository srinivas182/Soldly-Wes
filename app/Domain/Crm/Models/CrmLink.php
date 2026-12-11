<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Which SoldSolo record is which CRM record, and what each side held at the last sync. Comparing
 * against these values tells the engine which side changed which field.
 *
 * @property int $id
 * @property int $crm_connection_id
 * @property string $local_type
 * @property int $local_id
 * @property string $remote_type
 * @property string $remote_id
 * @property array<string, mixed>|null $local_values
 * @property array<string, mixed>|null $remote_values
 * @property bool $from_first_sync
 * @property bool $created_locally_by_sync
 * @property Carbon|null $synced_at
 */
class CrmLink extends Model
{
    protected $fillable = ['crm_connection_id', 'local_type', 'local_id', 'remote_type', 'remote_id', 'local_values', 'remote_values', 'from_first_sync', 'created_locally_by_sync', 'synced_at'];

    protected function casts(): array
    {
        return ['local_values' => 'array', 'remote_values' => 'array', 'from_first_sync' => 'boolean', 'created_locally_by_sync' => 'boolean', 'synced_at' => 'datetime'];
    }

    /** @return BelongsTo<CrmConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(CrmConnection::class, 'crm_connection_id');
    }
}
