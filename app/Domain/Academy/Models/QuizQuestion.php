<?php

namespace App\Domain\Academy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One multiple-choice question on a lesson (Sprint 41.1).
 *
 * @property int $id
 * @property int $lesson_id
 * @property string $question
 * @property list<string> $options
 * @property int $answer
 * @property string|null $explanation
 * @property int $position
 * @property int $level 1 easy, 2 medium, 3 hard (Sprint 42.2)
 * @property string $status live, review or rejected
 * @property string $source starter, hq or ai
 * @property-read Lesson $lesson
 */
class QuizQuestion extends Model
{
    public const LEVELS = [1 => 'Easy', 2 => 'Medium', 3 => 'Hard'];

    protected $table = 'academy_quiz_questions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'answer' => 'integer', 'level' => 'integer'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
