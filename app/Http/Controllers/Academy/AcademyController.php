<?php

namespace App\Http\Controllers\Academy;

use App\Domain\Academy\Academy;
use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\QuizQuestion;
use App\Domain\Academy\QuizEngine;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Coach\DailyCoachController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Leads\AgentActivityController;
use App\Http\Controllers\Leads\AppraisalQrController;
use App\Http\Controllers\Recognition\RecognitionController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The Academy for agency members (Sprint 41.1): HQ's courses plus the agency's own, lessons, quizzes, progress. */
class AcademyController extends Controller
{
    public function __construct(private readonly Academy $academy, private readonly CurrentAgency $current) {}

    public static function routes(string $area): void
    {
        Route::get('academy', [self::class, 'index'])->defaults('area', $area)->name('academy.index');
        Route::put('academy/goal', [self::class, 'goal'])->defaults('area', $area)->name('academy.goal'); // Sprint 42.1
        PracticeController::routes($area); // before {course}: "practice" is not a course (Sprint 41.3)
        DailyCoachController::routes($area); // the daily coach (Sprint 42.6)
        RecognitionController::routes($area); // 15-day recognition (Sprint 42.7)
        AppraisalQrController::routes($area); // Appraisal QR (Sprint 45.1)
        if ($area === 'agency') {
            AgencyAcademyController::routes(); // team progress and the agency's own courses (Sprint 41.4)
            AgentActivityController::routes(); // what each agent brings in (Sprint 47.2)
        }
        Route::get('academy/{course}', [self::class, 'course'])->defaults('area', $area)->where('course', '[a-z0-9-]+')->name('academy.course');
        Route::get('academy/{course}/lessons/{lesson}', [self::class, 'lesson'])->defaults('area', $area)->where('course', '[a-z0-9-]+')->whereNumber('lesson')->name('academy.lesson');
        Route::get('academy/{course}/certificate', [self::class, 'certificate'])->defaults('area', $area)->where('course', '[a-z0-9-]+')->name('academy.certificate');
        Route::post('academy/{course}/lessons/{lesson}/complete', [self::class, 'complete'])->defaults('area', $area)->where('course', '[a-z0-9-]+')->whereNumber('lesson')->middleware('throttle:30,1')->name('academy.complete');
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $courses = $this->academy->enabled() ? $this->academy->catalogue($user, $this->agencyId()) : collect();

        return Inertia::render('academy/index', [
            'area' => $this->area($request),
            'enabled' => $this->academy->enabled(),
            'courses' => $courses,
            'home' => $this->academy->enabled() ? $this->academy->home($user, $this->agencyId(), $courses) : null,
            'firstName' => explode(' ', trim($user->name))[0],
            'topics' => Course::TOPICS,
            // Sprint 41.4: principals and admins see team progress, and their own courses when HQ allows.
            'canManage' => $this->area($request) === 'agency' && $this->current->role()?->canManageTeam() === true,
            'ownCourses' => (bool) $this->current->get()?->academy_own_courses,
        ]);
    }

    /** The person's weekly lesson goal (Sprint 42.1). */
    public function goal(Request $request): RedirectResponse
    {
        $data = $request->validate(['weekly_goal' => ['required', 'integer', 'min:1', 'max:14']]);
        $this->academy->setWeeklyGoal($this->user($request), (int) $data['weekly_goal']);

        return back();
    }

    public function course(Request $request, string $course): Response
    {
        $model = $this->findCourse($course);
        /** @var list<int> $ids */
        $ids = $model->lessons->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $progress = $this->academy->progressFor($this->user($request), $ids);

        return Inertia::render('academy/course', [
            'area' => $this->area($request),
            'certificate' => $model->lessons->isNotEmpty() && $model->lessons->every(fn (Lesson $l) => isset($progress[$l->id]) && $progress[$l->id]->completed_at !== null),
            'course' => [...$this->academy->summary($model), 'outcomes' => $model->outcomes ?? [], 'checked_on' => $model->checked_on?->format('j F Y')],
            'lessons' => $model->lessons->map(fn (Lesson $l) => [
                'id' => $l->id,
                'title' => $l->title,
                'minutes' => $l->minutes,
                'video' => $l->player() !== null,
                'quiz' => min(QuizEngine::PER_QUIZ, $l->questions->where('status', 'live')->count()),
                'done' => isset($progress[$l->id]) && $progress[$l->id]->completed_at !== null,
                'score' => $progress[$l->id]->quiz_score ?? null,
            ])->values(),
        ]);
    }

    public function lesson(Request $request, string $course, int $lesson): Response
    {
        $model = $this->findCourse($course);
        $item = $model->lessons->firstWhere('id', $lesson);
        abort_unless($item instanceof Lesson, 404);
        $ids = $model->lessons->pluck('id')->values()->all();
        $at = (int) array_search($item->id, $ids, true);
        $user = $this->user($request);
        $progress = $this->academy->progressFor($user, [$item->id])[$item->id] ?? null;
        $engine = app(QuizEngine::class);
        $hasQuiz = $item->liveQuestions()->exists();
        // Keep the questions on screen until they're answered, so a page refresh doesn't swap them.
        $key = 'academy_quiz.'.$item->id;
        $kept = array_values(array_map('intval', (array) $request->session()->get($key, [])));
        $served = $kept !== [] ? $item->liveQuestions()->whereIn('id', $kept)->get() : collect();
        if ($served->isEmpty()) {
            $served = $engine->serve($user, $item);
            $request->session()->put($key, $served->pluck('id')->all());
        }

        return Inertia::render('academy/lesson', [
            'area' => $this->area($request),
            'course' => $this->academy->summary($model),
            'lesson' => [
                'id' => $item->id,
                'title' => $item->title,
                'body' => $item->body,
                'minutes' => $item->minutes,
                'embed' => $item->embedUrl(),
                'player' => $item->player(),
                'number' => $at + 1,
                'of' => count($ids),
            ],
            // Adaptive since Sprint 42.2: questions at the person's level, never one they've answered correctly.
            // The right answers are never sent before the person answers.
            'questions' => $served->map(fn (QuizQuestion $q) => ['id' => $q->id, 'question' => $q->question, 'options' => $q->options, 'level' => QuizQuestion::LEVELS[$q->level] ?? 'Easy'])->values(),
            'hasQuiz' => $hasQuiz,
            'mastered' => $hasQuiz && $served->isEmpty(),
            'level' => QuizQuestion::LEVELS[$engine->level($user, $item)],
            'progress' => ['done' => $progress?->completed_at !== null, 'score' => $progress?->quiz_score, 'attempts' => $progress->attempts ?? 0],
            'passMark' => Academy::PASS_MARK,
            'result' => $request->session()->get('academy_result'),
            'previous' => $ids[$at - 1] ?? null,
            'next' => $ids[$at + 1] ?? null,
        ]);
    }

    public function complete(Request $request, string $course, int $lesson): RedirectResponse
    {
        $model = $this->findCourse($course);
        $item = $model->lessons->firstWhere('id', $lesson);
        abort_unless($item instanceof Lesson, 404);
        $data = $request->validate(['answers' => ['array', 'max:10'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:9']]);
        $key = 'academy_quiz.'.$item->id;
        $served = array_values(array_map('intval', (array) $request->session()->pull($key, [])));
        $user = $this->user($request);
        if ($served === [] && $item->liveQuestions()->exists() && ! app(QuizEngine::class)->mastered($user, $item)) {
            return back()->withErrors(['answers' => 'Those questions have changed. Please answer the ones on screen.']);
        }
        $result = $this->academy->complete($user, $item, (array) ($data['answers'] ?? []), $this->agencyId(), $served);

        return back()->with('academy_result', $result);
    }

    /** A printable certificate once every lesson is finished (Sprint 41.4). */
    public function certificate(Request $request, string $course): Response
    {
        $model = $this->findCourse($course);
        $user = $this->user($request);
        $at = $this->academy->finished($user, $model);
        abort_if($at === null, 404);

        return Inertia::render('academy/certificate', [
            'area' => $this->area($request),
            'name' => $user->name,
            'course' => $model->title,
            'agency' => $this->current->get()?->name,
            'date' => $at->timezone('Australia/Sydney')->format('j F Y'),
            'reference' => strtoupper(substr(hash('sha256', $user->id.'|'.$model->id.'|'.$at->timestamp), 0, 10)),
        ]);
    }

    private function findCourse(string $slug): Course
    {
        abort_unless($this->academy->enabled(), 404);
        $course = $this->academy->find($slug, $this->agencyId());
        abort_if($course === null, 404);
        $course->load('lessons.questions');

        return $course;
    }

    private function agencyId(): ?int
    {
        return $this->current->id();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function area(Request $request): string
    {
        return (string) $request->route('area');
    }
}
