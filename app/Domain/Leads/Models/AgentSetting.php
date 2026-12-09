<?php

namespace App\Domain\Leads\Models;

use App\Domain\Geo\Models\Suburb;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An agent's routing profile in one agency: office, territory, property types, whether they are
 * working, who covers them while away, and how many unanswered leads they can hold.
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property int|null $office_id
 * @property list<string>|null $property_types
 * @property bool $working
 * @property Carbon|null $away_until
 * @property int|null $cover_user_id
 * @property int|null $lead_cap
 * @property Carbon|null $last_assigned_at
 * @property-read User $user
 * @property-read Collection<int, Suburb> $suburbs
 */
class AgentSetting extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'office_id', 'property_types', 'working', 'away_until', 'cover_user_id', 'lead_cap'];

    protected function casts(): array
    {
        return ['property_types' => 'array', 'working' => 'boolean', 'away_until' => 'datetime', 'last_assigned_at' => 'datetime', 'lead_cap' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Suburb, $this> */
    public function suburbs(): BelongsToMany
    {
        return $this->belongsToMany(Suburb::class, 'agent_territories');
    }

    public function available(): bool
    {
        return $this->working && ($this->away_until === null || $this->away_until->isPast());
    }
}
