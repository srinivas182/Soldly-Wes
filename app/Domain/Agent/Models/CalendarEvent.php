<?php

namespace App\Domain\Agent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A time in an agent's calendar: their own (busy, title only when not private) or one of
 * SoldSolo's appointments sent there (Sprint 14.4).
 *
 * @property int $id
 * @property int $calendar_connection_id
 * @property int $user_id
 * @property string $provider_event_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property bool $busy
 * @property string|null $title
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $source_hash
 */
class CalendarEvent extends Model
{
    protected $fillable = ['calendar_connection_id', 'user_id', 'provider_event_id', 'starts_at', 'ends_at', 'busy', 'title', 'source_type', 'source_id', 'source_hash'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'busy' => 'boolean'];
    }
}
