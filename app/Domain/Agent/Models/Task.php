<?php

namespace App\Domain\Agent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something an agent has to do, optionally about a contact, listing or prospect (Sprint 14.4).
 *
 * @property int $id
 * @property int $agency_id
 * @property int $user_id
 * @property int|null $created_by
 * @property string $title
 * @property string|null $notes
 * @property Carbon|null $due_at
 * @property string $repeat
 * @property string|null $about_type
 * @property int|null $about_id
 * @property string $source
 * @property Carbon|null $done_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Task extends Model
{
    public const REPEATS = ['none' => 'Doesn’t repeat', 'daily' => 'Every day', 'weekly' => 'Every week', 'fortnightly' => 'Every two weeks', 'monthly' => 'Every month'];

    public const ABOUT = ['contact', 'listing', 'deal'];

    protected $fillable = ['agency_id', 'user_id', 'created_by', 'title', 'notes', 'due_at', 'repeat', 'about_type', 'about_id', 'source', 'done_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function nextDue(): ?Carbon
    {
        $from = $this->due_at ?? now();

        return match ($this->repeat) {
            'daily' => $from->copy()->addDay(),
            'weekly' => $from->copy()->addWeek(),
            'fortnightly' => $from->copy()->addWeeks(2),
            'monthly' => $from->copy()->addMonthNoOverflow(),
            default => null,
        };
    }
}
