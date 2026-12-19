<?php

namespace App\Domain\Academy\Jobs;

use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Video\ScriptWriter;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** "Prepare the starter library" (Sprint 42.5): presenter scripts for every starter lesson without one. */
class WriteLibraryScripts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong;

    public const PROGRESS = 'academy:library-scripts';

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct()
    {
        $this->runLong();
    }

    public function handle(ScriptWriter $writer): void
    {
        $lessons = Lesson::query()->whereNull('script')->whereHas('course', fn ($q) => $q->whereNull('agency_id')->whereNotNull('starter_key'))->orderBy('course_id')->orderBy('position')->get();
        $done = 0;
        Cache::put(self::PROGRESS, ['done' => 0, 'total' => $lessons->count()], now()->addHours(3));
        foreach ($lessons as $lesson) {
            try {
                if (($script = $writer->write($lesson)) !== null && Lesson::query()->whereKey($lesson->id)->whereNull('script')->exists()) {
                    $lesson->forceFill(['script' => $script])->save();
                }
            } catch (Throwable) {
                // carry on; the lesson keeps "Write script with AI"
            }
            Cache::put(self::PROGRESS, ['done' => ++$done, 'total' => $lessons->count()], now()->addHours(3));
        }
        Cache::forget(self::PROGRESS);
    }
}
