<?php

namespace App\Domain\Academy\Models;

use App\Domain\Academy\Video\VideoStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lesson in a course (Sprint 41.1): text, an optional YouTube or Vimeo video, and a short quiz.
 *
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property string|null $body
 * @property string|null $video_provider youtube or vimeo
 * @property string|null $video_id
 * @property int $minutes
 * @property int $position
 * @property string|null $script presenter script (Sprint 42.4)
 * @property string|null $video_status queued, rendering, ready or failed
 * @property string|null $video_job
 * @property string|null $video_path
 * @property string|null $thumb_path
 * @property int|null $video_seconds
 * @property string|null $video_error
 * @property-read Course $course
 * @property-read Collection<int, QuizQuestion> $questions
 */
class Lesson extends Model
{
    protected $table = 'academy_lessons';

    protected $guarded = ['id'];

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<QuizQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Questions people can be asked (Sprint 42.2): AI-written ones wait for review first.
     *
     * @return HasMany<QuizQuestion, $this>
     */
    public function liveQuestions(): HasMany
    {
        return $this->questions()->where('status', 'live');
    }

    /**
     * How agents watch this lesson (Sprint 42.4): our own player for presenter videos, or a privacy-friendly
     * YouTube/Vimeo embed.
     *
     * @return array{kind: string, src: string, poster: string|null}|null
     */
    public function player(): ?array
    {
        if ($this->video_provider === 'hosted' && $this->video_status === 'ready') {
            $store = app(VideoStore::class);
            $src = $store->url($this->video_path);

            return $src === null ? null : ['kind' => 'file', 'src' => $src, 'poster' => $store->url($this->thumb_path)];
        }
        $embed = $this->embedUrl();

        return $embed === null ? null : ['kind' => 'embed', 'src' => $embed, 'poster' => null];
    }

    /** The privacy-friendly embed address, or null when the lesson has no video. */
    public function embedUrl(): ?string
    {
        return VideoLink::embed($this->video_provider, $this->video_id);
    }
}
