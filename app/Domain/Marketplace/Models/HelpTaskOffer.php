<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A task offered to one agency: its place in the shortlist, its price and the scores behind its
 * rank, when it was offered and how the agency answered.
 *
 * @property int $id
 * @property int $help_task_id
 * @property int $agency_id
 * @property int $rank
 * @property int $price_cents
 * @property array<string, mixed>|null $score
 * @property Carbon|null $offered_at
 * @property Carbon|null $expires_at
 * @property string $response waiting | suggested | accepted | declined | missed | withdrawn
 * @property Carbon|null $suggested_for another time the agency suggested
 * @property Carbon|null $responded_at
 * @property string|null $decline_reason
 * @property-read HelpTask $task
 * @property-read Agency $agency
 */
class HelpTaskOffer extends Model
{
    protected $fillable = ['help_task_id', 'agency_id', 'rank', 'price_cents', 'score', 'offered_at', 'expires_at', 'response', 'responded_at', 'decline_reason', 'suggested_for'];

    protected function casts(): array
    {
        return ['score' => 'array', 'offered_at' => 'datetime', 'expires_at' => 'datetime', 'responded_at' => 'datetime', 'suggested_for' => 'datetime', 'rank' => 'integer', 'price_cents' => 'integer'];
    }

    /** @return BelongsTo<HelpTask, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(HelpTask::class, 'help_task_id');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
