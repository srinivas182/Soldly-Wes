<?php

namespace App\Domain\Leads\Models;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One agent's place on a "match me" request (Sprint 29.5): offered, accepted, declined, or taken
 * when three others accepted first or the request closed.
 *
 * @property int $id
 * @property int $appraisal_match_id
 * @property int $agency_id
 * @property int $user_id
 * @property string $status
 * @property Carbon|null $answered_at
 * @property int|null $pipeline_deal_id
 * @property Carbon|null $created_at
 * @property-read AppraisalMatch $appraisalMatch
 * @property-read Agency $agency
 * @property-read User $user
 */
class AppraisalMatchAgent extends Model
{
    protected $fillable = ['appraisal_match_id', 'agency_id', 'user_id', 'status', 'answered_at', 'pipeline_deal_id'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<AppraisalMatch, $this>
     */
    public function appraisalMatch(): BelongsTo
    {
        return $this->belongsTo(AppraisalMatch::class);
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
