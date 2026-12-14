<?php

namespace App\Domain\Academy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's progress on one lesson (Sprint 41.1).
 *
 * @property int $id
 * @property int $user_id
 * @property int $lesson_id
 * @property int|null $agency_id
 * @property int|null $quiz_score
 * @property int $attempts
 * @property Carbon|null $completed_at
 */
class LessonProgress extends Model
{
    protected $table = 'academy_progress';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
