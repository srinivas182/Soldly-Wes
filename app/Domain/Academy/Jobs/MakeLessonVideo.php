<?php

namespace App\Domain\Academy\Jobs;

use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Video\LessonVideos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Asks HeyGen to start one lesson's video (Sprint 42.4); soldly:academy:videos collects it when it's done. */
class MakeLessonVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $lessonId) {}

    public function handle(LessonVideos $videos): void
    {
        $lesson = Lesson::query()->find($this->lessonId);
        if ($lesson !== null && $lesson->video_status === 'queued') {
            $videos->start($lesson);
        }
    }
}
