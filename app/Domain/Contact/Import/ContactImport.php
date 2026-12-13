<?php

namespace App\Domain\Contact\Import;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $agency_id
 * @property int|null $created_by
 * @property int|null $agent_id
 * @property string $source_name
 * @property string $file_path
 * @property string $status
 * @property array<string, mixed> $preview
 * @property array<string, string|null>|null $columns
 * @property array<string, int>|null $summary
 * @property Carbon|null $undo_until
 * @property Carbon $created_at
 */
class ContactImport extends Model
{
    protected $fillable = ['agency_id', 'created_by', 'source_name', 'file_path', 'status', 'preview', 'columns', 'summary', 'undo_until', 'agent_id'];

    protected function casts(): array
    {
        return ['preview' => 'array', 'columns' => 'array', 'summary' => 'array', 'undo_until' => 'datetime'];
    }

    public function canUndo(): bool
    {
        return $this->status === 'done' && $this->undo_until !== null && $this->undo_until->isFuture();
    }
}
