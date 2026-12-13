<?php

namespace App\Domain\Listing\Import;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One Switch to SoldSolo import: the file, its dry-run preview, the agent matching the agency
 * chose, and the result (undoable for 7 days).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $created_by
 * @property string $source_name
 * @property string $file_path
 * @property string $status
 * @property array<string, mixed> $preview
 * @property array<string, int|null>|null $agent_map
 * @property array<string, int>|null $summary
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $undo_until
 * @property Carbon $created_at
 */
class ListingImport extends Model
{
    protected $fillable = ['agency_id', 'created_by', 'source_name', 'file_path', 'status', 'preview', 'agent_map', 'summary', 'started_at', 'finished_at', 'undo_until', 'with_history'];

    protected function casts(): array
    {
        return ['preview' => 'array', 'agent_map' => 'array', 'summary' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'undo_until' => 'datetime', 'with_history' => 'boolean'];
    }

    /**
     * @return HasMany<ListingImportItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ListingImportItem::class);
    }

    public function canUndo(): bool
    {
        return $this->status === 'done' && $this->undo_until !== null && $this->undo_until->isFuture();
    }
}
