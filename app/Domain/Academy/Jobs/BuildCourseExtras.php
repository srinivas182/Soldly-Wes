<?php

namespace App\Domain\Academy\Jobs;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\QuestionWriter;
use App\Domain\Academy\ScenarioWriter;
use App\Domain\Academy\Video\LessonVideos;
use App\Domain\Academy\Video\ScriptWriter;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The rest of "one click" (Sprint 42.4): after the AI drafts a course, write each lesson's video script and its
 * question bank (live inside the draft, which a person reviews before publishing), three practice scenarios, and
 * optionally make the videos. Progress is kept for the course editor.
 */
class BuildCourseExtras implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $courseId, public readonly bool $makeVideos = false)
    {
        $this->runLong();
    }

    public static function progressKey(int $courseId): string
    {
        return 'academy:build:'.$courseId;
    }

    public function handle(ScriptWriter $scripts, QuestionWriter $questions, ScenarioWriter $scenarios, LessonVideos $videos): void
    {
        $course = Course::query()->find($this->courseId);
        if ($course === null) {
            return;
        }
        $lessons = $course->lessons()->get();
        $total = $lessons->count() + 1;
        $done = 0;
        $key = self::progressKey($course->id);
        Cache::put($key, ['done' => 0, 'total' => $total], now()->addHours(2));
        foreach ($lessons as $lesson) {
            try {
                if (blank($lesson->script) && ($script = $scripts->write($lesson)) !== null) {
                    $lesson->forceFill(['script' => $script])->save();
                }
                if ($lesson->liveQuestions()->count() < 6) {
                    $questions->write($lesson, [1 => 2, 2 => 2, 3 => 2], $course->status === 'draft' ? 'live' : 'review');
                }
            } catch (Throwable) {
                // one lesson failing doesn't stop the rest; HQ can use the per-lesson buttons
            }
            Cache::put($key, ['done' => ++$done, 'total' => $total], now()->addHours(2));
        }
        if (! $course->scenarios()->exists()) {
            $scenarios->write($course);
        }
        if ($this->makeVideos && $course->agency_id === null && $videos->ready()) {
            foreach ($course->lessons()->whereNotNull('script')->get() as $lesson) {
                try {
                    $videos->queue($lesson);
                } catch (Throwable) {
                    // shown on the lesson as failed or still waiting
                }
            }
        }
        Cache::forget($key);
    }
}
