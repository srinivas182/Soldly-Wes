<?php

namespace App\Domain\Leads\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An appraisal visit: when, where, the agent's checklist and what came of it.
 *
 * @property int $id
 * @property int $pipeline_deal_id
 * @property int $agent_id
 * @property Carbon $starts_at
 * @property int $minutes
 * @property string $location
 * @property array<string, bool>|null $checklist
 * @property string|null $outcome
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reminded_at
 * @property-read PipelineDeal $deal
 * @property-read User $agent
 */
class Appraisal extends Model
{
    protected $fillable = ['pipeline_deal_id', 'agent_id', 'starts_at', 'minutes', 'location', 'checklist', 'outcome'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'checklist' => 'array', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_at' => 'datetime', 'minutes' => 'integer'];
    }

    /** @return BelongsTo<PipelineDeal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(PipelineDeal::class, 'pipeline_deal_id');
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }
}
