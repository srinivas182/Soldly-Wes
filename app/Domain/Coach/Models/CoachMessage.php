<?php

namespace App\Domain\Coach\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One tip or cheer for one person on one day (Sprint 42.6).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $agency_id
 * @property Carbon $day
 * @property string $kind tip or cheer
 * @property string $text
 * @property string $source ai or library
 * @property Carbon|null $seen_at
 * @property Carbon|null $pushed_at
 */
class CoachMessage extends Model
{
    protected $table = 'coach_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date', 'seen_at' => 'datetime', 'pushed_at' => 'datetime'];
    }
}
