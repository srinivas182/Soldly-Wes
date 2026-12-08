<?php

namespace App\Domain\Shared\Outbox;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something that happened to a record, saved in the same transaction as the change.
 *
 * @property int $id
 * @property string $uuid
 * @property string $aggregate_type
 * @property int $aggregate_id
 * @property int|null $agency_id
 * @property string $event_type
 * @property array<string, mixed>|null $payload
 * @property int $version
 * @property Carbon $occurred_at
 */
class OutboxEvent extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return HasMany<OutboxDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(OutboxDelivery::class);
    }
}
