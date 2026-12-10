<?php

namespace App\Domain\Network\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A developer's login to their project (Sprint 18.4).
 *
 * @property int $id
 * @property int $project_id
 * @property string $email
 * @property int|null $user_id
 * @property string|null $token_hash
 * @property Carbon|null $invited_at
 * @property Carbon|null $accepted_at
 * @property-read Project $project
 */
class DeveloperAccess extends Model
{
    protected $table = 'project_developers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
