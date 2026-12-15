<?php

namespace App\Domain\Coach\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A person's daily coach settings (Sprint 42.6). People without a row get the defaults.
 *
 * @property int $user_id
 * @property string $show modal, card or off
 * @property bool $push_morning
 * @property bool $push_evening
 * @property string $morning_at HH:MM
 * @property string $evening_at HH:MM
 * @property bool $weekends
 * @property string $timezone
 */
class CoachPref extends Model
{
    protected $table = 'coach_prefs';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    public const TIMEZONES = [
        'Australia/Sydney' => 'NSW, Victoria, ACT and Tasmania',
        'Australia/Brisbane' => 'Queensland',
        'Australia/Adelaide' => 'South Australia',
        'Australia/Darwin' => 'Northern Territory',
        'Australia/Perth' => 'Western Australia',
    ];

    protected function casts(): array
    {
        return ['push_morning' => 'boolean', 'push_evening' => 'boolean', 'weekends' => 'boolean'];
    }

    public static function for(int $userId): self
    {
        return self::query()->find($userId) ?? new self(['user_id' => $userId, 'show' => 'modal', 'push_morning' => true, 'push_evening' => true,
            'morning_at' => '07:30', 'evening_at' => '18:30', 'weekends' => false, 'timezone' => 'Australia/Sydney']);
    }
}
