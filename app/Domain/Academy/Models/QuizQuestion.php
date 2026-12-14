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
 */
class QuizQuestion extends Model
{
    protected $table = 'academy_quiz_questions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'answer' => 'integer'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
