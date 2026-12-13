<?php

namespace App\Domain\Plans;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A follow-up plan (Sprint 33.4).
 *
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property string|null $key
 * @property string $name
 * @property string $trigger
 * @property list<array{type: string, days?: int, subject?: string, body?: string, title?: string, marketing?: bool}> $steps
 * @property bool $active
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class FollowUpPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'active' => 'boolean', 'approved_at' => 'datetime'];
    }

    public function sends(): bool
    {
        return $this->active && $this->approved_at !== null;
    }
}
