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
use Illuminate\Support\Facades\DB;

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
            'starter_key' => $c->starter_key,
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

    /**
     * The Academy home (Sprint 42.1): where to carry on, this week against the weekly goal, the learning streak,
     * practice average and the "First 30 days" path.
     *
     * @param  Collection<int, array<string, mixed>>  $catalogue  from catalogue()
     * @return array<string, mixed>
     */
    public function home(User $user, ?int $agencyId, Collection $catalogue): array
    {
        $tz = 'Australia/Sydney';
        $weekStart = now($tz)->startOfWeek()->utc();
        $lessonDays = LessonProgress::query()->where('user_id', $user->id)->whereNotNull('completed_at')->where('completed_at', '>=', now()->subDays(400))->pluck('completed_at');
        $practiceDays = SimSession::query()->where('user_id', $user->id)->where('status', 'finished')->where('finished_at', '>=', now()->subDays(400))->pluck('finished_at');
        $days = collect([...$lessonDays->all(), ...$practiceDays->all()])->filter()
            ->map(fn ($d) => Carbon::parse($d)->timezone($tz)->toDateString())->unique()->flip();

        $streak = 0;
        $day = now($tz);
        if (! $days->has($day->toDateString())) {
            $day = $day->subDay(); // today doesn't break the streak until it's over
        }
        while ($days->has($day->toDateString())) {
            $streak++;
            $day = $day->subDay();
        }

        $practice = SimSession::query()->where('user_id', $user->id)->where('status', 'finished');
        $path = [];
        foreach (StarterLibrary::FIRST_30_DAYS as $key) {
            $c = $catalogue->first(fn (array $row) => ($row['starter_key'] ?? null) === $key && ! $row['from_agency']);
            if ($c !== null) {
                $path[] = ['slug' => $c['slug'], 'title' => $c['title'], 'percent' => $c['percent']];
            }
        }

        return [
            'continue' => $this->continueLesson($user, $catalogue, $path),
            'weekly_goal' => (int) (DB::table('academy_learners')->where('user_id', $user->id)->value('weekly_goal') ?? 3),
            'this_week' => LessonProgress::query()->where('user_id', $user->id)->where('completed_at', '>=', $weekStart)->count(),
            'streak' => $streak,
            'finished' => $catalogue->where('percent', 100)->count(),
            'practice_count' => (clone $practice)->count(),
            'practice_average' => ($avg = (clone $practice)->avg('score')) === null ? null : (int) round((float) $avg),
            'path' => $path,
        ];
    }

    /**
     * The next lesson: in the course touched most recently and not finished, else the first unfinished course
     * on the path, else the first unfinished course.
     *
     * @param  Collection<int, array<string, mixed>>  $catalogue
     * @param  list<array{slug: string, title: string, percent: int}>  $path
     * @return array<string, mixed>|null
     */
    private function continueLesson(User $user, Collection $catalogue, array $path): ?array
    {
        $open = $catalogue->filter(fn (array $c) => $c['percent'] < 100 && $c['lessons'] > 0)->keyBy('id');
        if ($open->isEmpty()) {
            return null;
        }
        $recent = LessonProgress::query()->where('academy_progress.user_id', $user->id)
            ->join('academy_lessons', 'academy_lessons.id', '=', 'academy_progress.lesson_id')
            ->whereIn('academy_lessons.course_id', $open->keys()->all())
            ->orderByDesc('academy_progress.updated_at')->value('academy_lessons.course_id');
        $course = $recent !== null ? $open->get((int) $recent) : null;
        if ($course === null) {
            foreach ($path as $step) {
                if ($step['percent'] < 100 && ($found = $open->firstWhere('slug', $step['slug'])) !== null) {
                    $course = $found;
                    break;
                }
            }
        }
        $course ??= $open->first();
        $lessons = Lesson::query()->where('course_id', $course['id'])->orderBy('position')->orderBy('id')->get(['id', 'title', 'minutes']);
        $done = $this->completedLessonIds($user, array_values($lessons->pluck('id')->map(fn ($id) => (int) $id)->all()));
        $next = $lessons->first(fn (Lesson $l) => ! isset($done[$l->id])) ?? $lessons->first();
        if ($next === null) {
            return null;
        }

        return ['course' => $course['title'], 'slug' => $course['slug'], 'topic' => $course['topic'], 'percent' => $course['percent'],
            'lesson_id' => $next->id, 'lesson' => $next->title, 'minutes' => $next->minutes, 'number' => $lessons->search(fn (Lesson $l) => $l->id === $next->id) + 1, 'of' => $lessons->count()];
    }

    public function setWeeklyGoal(User $user, int $goal): void
    {
        DB::table('academy_learners')->updateOrInsert(['user_id' => $user->id], ['weekly_goal' => max(1, min(14, $goal)), 'updated_at' => now(), 'created_at' => now()]);
    }
}
