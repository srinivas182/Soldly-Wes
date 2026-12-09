<?php

namespace App\Domain\Marketplace\Models;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A verified review: only the seller who booked, only for a confirmed job, within 30 days.
 *
 * @property int $id
 * @property int $help_task_id
 * @property int $agency_id
 * @property int|null $agent_profile_id
 * @property int $seller_id
 * @property int $stars
 * @property string|null $text
 * @property string $task_type
 * @property string|null $suburb
 * @property string $status live | reported | removed
 * @property string|null $reply
 * @property Carbon|null $replied_at
 * @property int|null $replied_by
 * @property string|null $report_reason
 * @property Carbon|null $reported_at
 * @property string|null $removed_reason
 * @property Carbon|null $removed_at
 * @property int|null $removed_by
 * @property Carbon $created_at
 * @property-read Agency $agency
 * @property-read User $seller
 * @property-read HelpTask $task
 */
class AgencyReview extends Model
{
    protected $fillable = ['help_task_id', 'agency_id', 'agent_profile_id', 'seller_id', 'stars', 'text', 'task_type', 'suburb', 'status'];

    protected function casts(): array
    {
        return ['stars' => 'integer', 'replied_at' => 'datetime', 'reported_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<HelpTask, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(HelpTask::class, 'help_task_id');
    }

    /**
     * What the public sees: first name only, stars, words, the task and suburb, and the reply.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'stars' => $this->stars,
            'text' => $this->text,
            'by' => strtok($this->seller->name, ' ') ?: 'A seller',
            'task' => (string) config("marketplace.tasks.{$this->task_type}.label", $this->task_type),
            'suburb' => $this->suburb,
            'date' => $this->created_at->format('F Y'),
            'reply' => $this->reply,
        ];
    }
}
