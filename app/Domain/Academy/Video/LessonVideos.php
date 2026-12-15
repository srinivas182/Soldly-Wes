<?php

namespace App\Domain\Academy\Video;

use App\Domain\Academy\Jobs\MakeLessonVideo;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Shared\Settings\Settings;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lesson presenter videos (Sprint 42.4): queue a script with HQ's presenter, check HeyGen until it's done, then copy
 * the video and thumbnail into our storage. A lesson is queued, rendering, ready or failed.
 */
class LessonVideos
{
    public function __construct(private readonly HeyGen $heygen, private readonly VideoStore $store, private readonly Settings $settings) {}

    /** @return array{avatar_id: string, voice_id: string, avatar_name: string, voice_name: string, image: string|null}|null */
    public function presenter(): ?array
    {
        $p = $this->settings->get('academy.presenter');
        if (! is_array($p) || ! is_string($p['avatar_id'] ?? null) || ! is_string($p['voice_id'] ?? null)) {
            return null;
        }

        return ['avatar_id' => $p['avatar_id'], 'voice_id' => $p['voice_id'], 'avatar_name' => (string) ($p['avatar_name'] ?? ''), 'voice_name' => (string) ($p['voice_name'] ?? ''),
            'image' => is_string($p['image'] ?? null) ? $p['image'] : null];
    }

    public function ready(): bool
    {
        return $this->heygen->available() && $this->presenter() !== null;
    }

    /**
     * Minutes and estimated cost (US dollars) for these lessons' scripts.
     *
     * @param  iterable<Lesson>  $lessons
     * @return array{lessons: int, minutes: float, cost: float}
     */
    public function estimate(iterable $lessons): array
    {
        $n = 0;
        $minutes = 0.0;
        foreach ($lessons as $l) {
            $n++;
            $minutes += ScriptWriter::minutes($l->script);
        }

        return ['lessons' => $n, 'minutes' => round($minutes, 1), 'cost' => round($minutes * (float) config('academy.heygen.cost_per_minute'), 2)];
    }

    /** Queue one lesson's video. */
    public function queue(Lesson $lesson): void
    {
        if (! $this->ready()) {
            throw ValidationException::withMessages(['video' => 'Connect HeyGen in Integrations and choose a presenter first.']);
        }
        if ($lesson->course->needsSignOff()) {
            throw ValidationException::withMessages(['video' => "Sign off \"{$lesson->course->title}\" in the video library before making its videos."]);
        }
        if (trim((string) $lesson->script) === '') {
            throw ValidationException::withMessages(['video' => "\"{$lesson->title}\" has no script yet."]);
        }
        if (in_array($lesson->video_status, ['queued', 'rendering'], true)) {
            return;
        }
        $lesson->forceFill(['video_status' => 'queued', 'video_error' => null, 'video_job' => null])->save();
        MakeLessonVideo::dispatch($lesson->id);
    }

    /** Called by the job: ask HeyGen to start rendering. */
    public function start(Lesson $lesson): void
    {
        $p = $this->presenter();
        if ($p === null || trim((string) $lesson->script) === '') {
            $lesson->forceFill(['video_status' => 'failed', 'video_error' => 'No presenter or script.'])->save();

            return;
        }
        try {
            $id = $this->heygen->generate((string) $lesson->script, $p['avatar_id'], $p['voice_id'], $lesson->title);
        } catch (Throwable $e) {
            $lesson->forceFill(['video_status' => 'failed', 'video_error' => mb_substr($e->getMessage(), 0, 300)])->save();

            return;
        }
        $lesson->forceFill(['video_status' => 'rendering', 'video_job' => $id])->save();
    }

    /** Check every rendering video once; finished ones are copied into our storage. Returns how many finished. */
    public function poll(): int
    {
        $done = 0;
        foreach (Lesson::query()->where('video_status', 'rendering')->whereNotNull('video_job')->limit(50)->get() as $lesson) {
            try {
                $s = $this->heygen->status((string) $lesson->video_job);
            } catch (Throwable) {
                continue; // try again next time
            }
            if ($s['status'] === 'failed') {
                $lesson->forceFill(['video_status' => 'failed', 'video_error' => mb_substr($s['error'] ?? 'HeyGen could not make this video.', 0, 300)])->save();
            } elseif ($s['status'] === 'completed' && $s['video_url'] !== null) {
                try {
                    $stem = 'videos/'.$lesson->id.'-'.Str::lower(Str::random(16));
                    $this->store->put($stem.'.mp4', $this->heygen->download($s['video_url']), 'video/mp4');
                    $thumb = null;
                    if ($s['thumbnail_url'] !== null) {
                        $thumb = $stem.'.jpg';
                        $this->store->put($thumb, $this->heygen->download($s['thumbnail_url']), 'image/jpeg');
                    }
                } catch (Throwable) {
                    continue; // keep "rendering" and copy it next time
                }
                $lesson->forceFill(['video_status' => 'ready', 'video_provider' => 'hosted', 'video_id' => null, 'video_path' => $stem.'.mp4', 'thumb_path' => $thumb,
                    'video_seconds' => $s['duration'] !== null ? (int) round($s['duration']) : null, 'video_error' => null, 'video_job' => null])->save();
                $done++;
            }
        }

        return $done;
    }
}
