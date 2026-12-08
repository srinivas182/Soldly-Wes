<?php

namespace App\Domain\Shared\Outbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One consumer's handling of one outbox event.
 *
 * @property int $id
 * @property int $outbox_event_id
 * @property string $consumer
 * @property string $aggregate_key
 * @property string $status
 * @property int $attempts
 * @property Carbon $available_at
 * @property string|null $last_error
 * @property Carbon|null $processed_at
 */
class OutboxDelivery extends Model
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OutboxEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(OutboxEvent::class, 'outbox_event_id');
    }
}
