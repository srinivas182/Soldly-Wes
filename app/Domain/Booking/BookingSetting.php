<?php

namespace App\Domain\Booking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An agent's booking times (Sprint 33.3).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property bool $enabled
 * @property list<string> $kinds
 * @property array<int|string, list<array{0: string, 1: string}>> $hours ISO weekday (1 = Monday) => ranges
 * @property int $buffer_minutes
 * @property int $travel_minutes
 * @property int $notice_hours
 * @property int $days_ahead
 * @property string|null $video_link
 * @property string $timezone
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class BookingSetting extends Model
{
    protected $fillable = ['agency_id', 'user_id', 'enabled', 'kinds', 'hours', 'buffer_minutes', 'travel_minutes', 'notice_hours', 'days_ahead', 'video_link', 'timezone'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'kinds' => 'array', 'hours' => 'array'];
    }
}
