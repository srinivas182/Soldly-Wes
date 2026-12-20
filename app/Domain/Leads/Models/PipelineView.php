<?php

namespace App\Domain\Leads\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A saved view of the pipeline (Sprint 50.9): a name and the filters, for one person or the whole agency.
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property string $name
 * @property array<string, mixed> $filters
 */
class PipelineView extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'name', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
