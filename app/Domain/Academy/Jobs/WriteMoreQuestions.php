<?php

namespace App\Domain\Academy\Jobs;

use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\QuestionWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Tops up a lesson's question bank in the background (Sprint 42.2); new questions wait for review. */
class WriteMoreQuestions implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $lessonId) {}

    public function handle(QuestionWriter $writer): void
    {
        $lesson = Lesson::query()->find($this->lessonId);
        if ($lesson !== null && $lesson->questions()->where('status', 'review')->count() < 12) {
            $writer->write($lesson);
        }
    }
}
