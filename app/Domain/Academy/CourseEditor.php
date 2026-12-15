<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\QuizQuestion;
use App\Domain\Academy\Models\VideoLink;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Writing courses (Sprint 41): HQ edits common courses (agency null); in 41.4 agencies HQ allows edit their own.
 * The owner (HQ or the agency) is always passed in, never taken from the request.
 */
class CourseEditor
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public static function courseRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'summary' => ['nullable', 'string', 'max:400'],
            'topic' => ['required', Rule::in(array_keys(Course::TOPICS))],
            'level' => ['required', Rule::in(array_keys(Course::LEVELS))],
        ];
    }

    /** @return array<string, mixed> */
    public static function lessonRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:20000'],
            'video_url' => ['nullable', 'string', 'max:300'],
            'script' => ['nullable', 'string', 'max:9000'],
            'minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'questions' => ['array', 'max:30'],
            'questions.*.question' => ['required', 'string', 'max:300'],
            'questions.*.options' => ['required', 'array', 'min:2', 'max:5'],
            'questions.*.options.*' => ['required', 'string', 'max:200'],
            'questions.*.answer' => ['required', 'integer', 'min:0'],
            'questions.*.explanation' => ['nullable', 'string', 'max:400'],
            'questions.*.level' => ['nullable', 'integer', 'min:1', 'max:3'],
            'questions.*.id' => ['nullable', 'integer'],
        ];
    }

    /** @param array{title: string, summary?: string|null, topic: string, level: string} $data */
    public function create(?int $agencyId, array $data, User $by, bool $aiDraft = false): Course
    {
        $course = Course::query()->create([
            'agency_id' => $agencyId,
            'title' => $data['title'],
            'slug' => $this->slug($agencyId, $data['title']),
            'summary' => $data['summary'] ?? null,
            'topic' => $data['topic'],
            'level' => $data['level'],
            'status' => 'draft',
            'ai_draft' => $aiDraft,
            'position' => (int) Course::query()->where('agency_id', $agencyId)->max('position') + 1,
            'created_by' => $by->id,
        ]);
        $this->audit->log('academy.course_created', $course, [], ['title' => $course->title], $by);

        return $course;
    }

    /** @param array{title: string, summary?: string|null, topic: string, level: string} $data */
    public function update(Course $course, array $data, User $by): void
    {
        $old = $course->only(['title', 'summary', 'topic', 'level']);
        $course->forceFill(['title' => $data['title'], 'summary' => $data['summary'] ?? null, 'topic' => $data['topic'], 'level' => $data['level'], 'ai_draft' => false, 'hq_edited' => true, 'reviewed_by' => null, 'reviewed_at' => null])->save();
        $this->audit->log('academy.course_changed', $course, $old, $course->only(['title', 'summary', 'topic', 'level']), $by);
    }

    /** Publish (only with at least one lesson) or take back to draft. */
    public function setStatus(Course $course, string $status, User $by): void
    {
        if ($status === 'published' && ! $course->lessons()->exists()) {
            throw ValidationException::withMessages(['status' => 'Add at least one lesson before publishing.']);
        }
        $old = $course->status;
        $course->forceFill(['status' => $status])->save();
        $this->audit->log('academy.course_'.$status, $course, ['status' => $old], ['status' => $status], $by);
    }

    public function delete(Course $course, User $by): void
    {
        $this->audit->log('academy.course_deleted', $course, ['title' => $course->title], [], $by);
        $course->delete();
    }

    /**
     * Add or update a lesson and replace its quiz.
     *
     * @param  array<string, mixed>  $data  validated with lessonRules()
     */
    public function saveLesson(Course $course, ?Lesson $lesson, array $data, User $by): Lesson
    {
        $video = null;
        $url = trim((string) ($data['video_url'] ?? ''));
        $keepHosted = $url === '' && $lesson?->video_provider === 'hosted'; // a presenter video stays unless replaced
        if ($url !== '') {
            $video = VideoLink::parse($url);
            if ($video === null) {
                throw ValidationException::withMessages(['video_url' => 'Paste a YouTube or Vimeo video link.']);
            }
        }
        /** @var list<array{id?: int|string|null, question: string, options: list<string>, answer: int|string, explanation?: string|null, level?: int|string|null}> $questions */
        $questions = array_values((array) ($data['questions'] ?? []));
        foreach ($questions as $i => $q) {
            if ((int) $q['answer'] >= count($q['options'])) {
                throw ValidationException::withMessages(["questions.{$i}.answer" => 'Choose which answer is right.']);
            }
        }

        return DB::transaction(function () use ($course, $lesson, $data, $video, $questions, $by, $keepHosted): Lesson {
            $fields = [
                'title' => (string) $data['title'],
                'body' => $data['body'] ?? null,
                'video_provider' => $keepHosted ? 'hosted' : ($video['provider'] ?? null),
                'video_id' => $keepHosted ? null : ($video['id'] ?? null),
                'minutes' => (int) $data['minutes'],
            ];
            if (array_key_exists('script', $data)) {
                $fields['script'] = filled($data['script']) ? trim((string) $data['script']) : null;
            }
            if ($lesson === null) {
                $lesson = $course->lessons()->create([...$fields, 'position' => (int) $course->lessons()->max('position') + 1]);
            } else {
                $lesson->forceFill($fields)->save();
            }
            // Live questions keep their IDs (and people's answers); ones removed here go; questions waiting for
            // review are handled in the review list (Sprint 42.2).
            $keep = [];
            foreach ($questions as $i => $q) {
                $fields = [
                    'question' => $q['question'],
                    'options' => array_map('strval', $q['options']),
                    'answer' => (int) $q['answer'],
                    'explanation' => $q['explanation'] ?? null,
                    'level' => max(1, min(3, (int) ($q['level'] ?? 1))),
                    'position' => $i,
                ];
                $row = isset($q['id']) ? $lesson->liveQuestions()->find((int) $q['id']) : null;
                if ($row !== null) {
                    $row->forceFill($fields)->save();
                } else {
                    $row = $lesson->questions()->create([...$fields, 'status' => 'live', 'source' => 'hq']);
                }
                $keep[] = $row->id;
            }
            $lesson->liveQuestions()->whereNotIn('id', $keep)->delete();
            $course->forceFill(['ai_draft' => false, 'hq_edited' => true, 'reviewed_by' => null, 'reviewed_at' => null])->save(); // changed: check again
            $this->audit->log('academy.lesson_saved', $course, [], ['lesson' => $lesson->title], $by);

            return $lesson;
        });
    }

    public function deleteLesson(Lesson $lesson, User $by): void
    {
        $course = $lesson->course;
        $lesson->delete();
        $course->forceFill(['hq_edited' => true, 'reviewed_by' => null, 'reviewed_at' => null])->save();
        if (! $course->lessons()->exists() && $course->status === 'published') {
            $course->forceFill(['status' => 'draft'])->save();
        }
        $this->audit->log('academy.lesson_deleted', $course, ['lesson' => $lesson->title], [], $by);
    }

    /** Move a lesson one place up (-1) or down (+1). */
    public function moveLesson(Lesson $lesson, int $direction): void
    {
        /** @var list<int> $ids */
        $ids = $lesson->course->lessons()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $at = array_search($lesson->id, $ids, true);
        if ($at === false) {
            return;
        }
        $to = $at + ($direction < 0 ? -1 : 1);
        if (! isset($ids[$to])) {
            return;
        }
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        foreach ($ids as $pos => $id) {
            Lesson::query()->whereKey($id)->update(['position' => $pos]);
        }
        $lesson->course->forceFill(['hq_edited' => true])->save();
    }

    private function slug(?int $agencyId, string $title): string
    {
        $base = Str::limit(Str::slug($title), 120, '') ?: 'course';
        $base = in_array($base, ['practice', 'team', 'manage'], true) ? $base.'-course' : $base; // those paths are taken
        $slug = $base;
        $n = 2;
        while (Course::query()->where('agency_id', $agencyId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    /**
     * Approve, edit-and-approve or reject a question the AI wrote (Sprint 42.2).
     *
     * @param  array{question?: string, options?: list<string>, answer?: int|string, explanation?: string|null, level?: int|string}  $edits
     */
    public function review(QuizQuestion $question, string $decision, array $edits, User $by): void
    {
        if ($decision === 'approve') {
            $fields = ['status' => 'live'];
            foreach (['question', 'explanation'] as $k) {
                if (array_key_exists($k, $edits)) {
                    $fields[$k] = $edits[$k];
                }
            }
            if (isset($edits['options'])) {
                $fields['options'] = array_map('strval', $edits['options']);
            }
            if (isset($edits['answer'])) {
                $fields['answer'] = (int) $edits['answer'];
            }
            if (isset($edits['level'])) {
                $fields['level'] = max(1, min(3, (int) $edits['level']));
            }
            if (($fields['answer'] ?? $question->answer) >= count($fields['options'] ?? $question->options)) {
                throw ValidationException::withMessages(['answer' => 'Choose which answer is right.']);
            }
            $question->forceFill($fields)->save();
        } else {
            $question->forceFill(['status' => 'rejected'])->save();
        }
        $this->audit->log('academy.question_'.($decision === 'approve' ? 'approved' : 'rejected'), $question->lesson->course, [], ['question' => $question->question], $by);
    }
}
