<?php

namespace App\Domain\Copilot\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A plain-language search an agent kept, to run again (Sprint 14.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property string $name
 * @property array{type: string, listing_id?: int|null, days?: int|null} $query
 */
class CopilotSavedSearch extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'name', 'query'];

    protected function casts(): array
    {
        return ['query' => 'array'];
    }
}
