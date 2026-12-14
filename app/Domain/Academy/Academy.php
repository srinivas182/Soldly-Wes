<?php

namespace App\Domain\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\LessonProgress;
use App\Domain\Academy\Models\SimSession;
use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Academy (Sprint 41): on for every agency package by default. Members see HQ's published courses
 * plus their own agency's; progress is kept per person and lesson.
 */
class Academy
{
    public const PASS_MARK = 70; // percent; a lesson with a quiz is complete at or above this

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('academy.enabled', true);
    }

    /**
     * Courses this person can see, with their progress.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function catalogue(User $user, ?int $agencyId): Collection
    {
        $courses = Course::query()->visibleTo($agencyId)->withCount('lessons')->with('lessons:id,course_id,minutes')
            ->orderByRaw('agency_id is not null')->orderBy('position')->orderBy('id')->get();
        /** @var list<int> $all */
        $all = $courses->flatMap(fn (Course $c) => $c->lessons->pluck('id'))->map(fn ($id) => (int) $id)->values()->all();
        $done = $this->completedLessonIds($user, $all);

        /** @var Collection<int, array<string, mixed>> $list */
        $list = $courses->map(function (Course $c) use ($done): array {
            $ids = $c->lessons->pluck('id');
            $finished = $ids->filter(fn (int $id) => isset($done[$id]))->count();

            return [
                ...$this->summary($c),
                'lessons' => $ids->count(),
                'minutes' => (int) $c->lessons->sum('minutes'),
                'finished' => $finished,
                'percent' => $ids->count() > 0 ? (int) round($finished / $ids->count() * 100) : 0,
            ];
        })->values();

        return $list;
    }

    /** @return array<string, mixed> */
    public function summary(Course $c): array
    {
        return [
            'id' => $c->id,
            'slug' => $c->slug,
            'title' => $c->title,
            'summary' => $c->summary,
            'topic' => $c->topic,
            'topic_label' => Course::TOPICS[$c->topic] ?? ucfirst($c->topic),
            'level' => Course::LEVELS[$c->level] ?? ucfirst($c->level),
            'from_agency' => $c->agency_id !== null,
        ];
    }

    /** A published course this agency's members may open, by slug (agency courses win over HQ's on a clash). */
    public function find(string $slug, ?int $agencyId): ?Course
    {
        return Course::query()->visibleTo($agencyId)->where('slug', $slug)->orderByRaw('agency_id is null')->first();
    }

    /**
     * @param  list<int>  $lessonIds
     * @return array<int, LessonProgress>
     */
    public function progressFor(User $user, array $lessonIds): array
    {
        return LessonProgress::query()->where('user_id', $user->id)->whereIn('lesson_id', $lessonIds)->get()->keyBy('lesson_id')->all();
    }

    /**
     * @param  list<int>  $lessonIds
     * @return array<int, true>
     */
    public function completedLessonIds(User $user, array $lessonIds): array
    {
        if ($lessonIds === []) {
            return [];
        }

        $done = [];
        foreach (LessonProgress::query()->where('user_id', $user->id)->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')->pluck('lesson_id') as $id) {
            $done[(int) $id] = true;
        }

        return $done;
    }

    /**
     * Mark a lesson done. With a quiz, the answers are marked: it's complete at the pass mark or above
     * and the best score is kept.
     *
     * @param  array<int|string, mixed>  $answers  question id => chosen option index
     * @return array{score: int|null, passed: bool, results: list<array{id: int, correct: bool, answer: int, explanation: string|null}>}
     */
    public function complete(User $user, Lesson $lesson, array $answers, ?int $agencyId): array
    {
        $questions = $lesson->questions;
        $results = [];
        $score = null;
        if ($questions->isNotEmpty()) {
            $right = 0;
            foreach ($questions as $q) {
                $chosen = $answers[$q->id] ?? $answers[(string) $q->id] ?? null;
                $correct = is_numeric($chosen) && (int) $chosen === $q->answer;
                $right += $correct ? 1 : 0;
                $results[] = ['id' => $q->id, 'correct' => $correct, 'answer' => $q->answer, 'explanation' => $q->explanation];
            }
            $score = (int) round($right / $questions->count() * 100);
        }
        $passed = $score === null || $score >= self::PASS_MARK;

        $row = LessonProgress::query()->firstOrNew(['user_id' => $user->id, 'lesson_id' => $lesson->id]);
        $row->agency_id = $agencyId ?? $row->agency_id;
        $row->attempts = ($row->attempts ?? 0) + 1;
        if ($score !== null) {
            $row->quiz_score = max($row->quiz_score ?? 0, $score);
        }
        if ($passed && $row->completed_at === null) {
            $row->completed_at = now();
        }
        $row->save();

        return ['score' => $score, 'passed' => $passed, 'results' => $results];
    }

    /**
     * A course is finished when every lesson in it is (Sprint 41.4 certificates).
     */
    public function finished(User $user, Course $course): ?Carbon
    {
        /** @var list<int> $ids */
        $ids = $course->lessons()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        if ($ids === []) {
            return null;
        }
        $rows = LessonProgress::query()->where('user_id', $user->id)->whereIn('lesson_id', $ids)->whereNotNull('completed_at')->get();

        return $rows->count() === count($ids) ? $rows->max('completed_at') : null;
    }

    /**
     * Team progress for a principal (Sprint 41.4): per active member, lessons and courses finished, average quiz
     * score, practice sessions and average practice score, and when they last learnt.
     *
     * @return list<array<string, mixed>>
     */
    public function team(Agency $agency): array
    {
        $courses = Course::query()->visibleTo($agency->id)->with('lessons:id,course_id')->get();
        $lessonIds = $courses->flatMap(fn (Course $c) => $c->lessons->pluck('id'))->map(fn ($id) => (int) $id)->values()->all();
        $members = $agency->members()->orderBy('name')->get();
        $userIds = $members->pluck('id')->all();
        $progress = LessonProgress::query()->whereIn('user_id', $userIds)->whereIn('lesson_id', $lessonIds)->get()->groupBy('user_id');
        $practice = SimSession::query()->where('agency_id', $agency->id)->whereIn('user_id', $userIds)->where('status', 'finished')
            ->selectRaw('user_id, count(*) as n, avg(score) as avg_score, max(finished_at) as last_at')->groupBy('user_id')->get()->keyBy('user_id');

        $rows = [];
        foreach ($members as $u) {
            $rows[] = $this->memberRow($u, $progress->get($u->id, collect()), $practice->get($u->id), $courses, count($lessonIds));
        }

        return $rows;
    }

    /**
     * @param  Collection<int, LessonProgress>  $rows
     * @param  \Illuminate\Database\Eloquent\Collection<int, Course>  $courses
     * @return array<string, mixed>
     */
    private function memberRow(User $u, Collection $rows, ?SimSession $p, \Illuminate\Database\Eloquent\Collection $courses, int $lessonsTotal): array
    {
        $done = $rows->whereNotNull('completed_at')->pluck('lesson_id')->map(fn ($id) => (int) $id)->flip();
        $finishedCourses = $courses->filter(fn (Course $c) => $c->lessons->isNotEmpty() && $c->lessons->every(fn ($l) => $done->has($l->id)))->count();
        $scores = $rows->whereNotNull('quiz_score')->pluck('quiz_score');
        $last = collect([$rows->max('updated_at'), $p?->getAttribute('last_at')])->filter()->map(fn ($d) => Carbon::parse($d))->max();

        return [
            'id' => $u->id,
            'name' => $u->name,
            'role' => $u->getRelationValue('pivot')?->getAttribute('role'),
            'lessons' => $done->count(),
            'lessons_total' => $lessonsTotal,
            'courses' => $finishedCourses,
            'courses_total' => $courses->count(),
            'quiz' => $scores->isEmpty() ? null : (int) round((float) $scores->avg()),
            'practice' => (int) ($p?->getAttribute('n') ?? 0),
            'practice_score' => $p === null ? null : (int) round((float) $p->getAttribute('avg_score')),
            'last' => $last?->timezone('Australia/Sydney')->format('j M Y'),
        ];
    }
}
