<?php

namespace App\Domain\Agency\Move\Import;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * One "Bring your data" import: the files an agency dropped in, what they were recognised as, the
 * preview, and what was brought in (Sprint 34.2).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $created_by
 * @property string $vendor
 * @property string $status
 * @property list<array<string, mixed>> $files
 * @property array<string, mixed> $preview
 * @property array<string, mixed>|null $summary
 * @property int $progress
 * @property list<int>|null $contact_import_ids
 * @property int|null $listing_import_id
 * @property Carbon|null $undo_until
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MoveImport extends Model
{
    protected $fillable = ['agency_id', 'created_by', 'vendor', 'status', 'files', 'preview', 'summary', 'progress', 'contact_import_ids', 'listing_import_id', 'undo_until'];

    protected function casts(): array
    {
        return ['files' => 'array', 'preview' => 'array', 'summary' => 'array', 'contact_import_ids' => 'array', 'undo_until' => 'datetime'];
    }

    public function canUndo(): bool
    {
        return $this->status === 'done' && $this->undo_until !== null && $this->undo_until->isFuture();
    }
}
