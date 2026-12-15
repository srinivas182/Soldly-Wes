<?php

namespace App\Http\Controllers\Academy;

use App\Domain\Academy\Academy;
use App\Domain\Academy\CourseBuilder;
use App\Domain\Academy\CourseEditor;
use App\Domain\Academy\Jobs\BuildCourseExtras;
use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\QuizQuestion;
use App\Domain\Academy\Models\VideoLink;
use App\Domain\Academy\QuestionWriter;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Admin\AcademyController as AdminAcademy;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's side of the Academy (Sprint 41.4), for principals and admins: team progress, and the agency's
 * own courses when HQ has switched that on. Agency courses are always scoped to the current agency.
 */
class AgencyAcademyController extends Controller
{
    private const BASE = '/agency/academy/manage';

    public function __construct(
        private readonly Academy $academy,
        private readonly CourseEditor $editor,
        private readonly CourseBuilder $builder,
        private readonly AiCredits $credits,
        private readonly CurrentAgency $current,
    ) {}

    /** Registered before {course}, so "team" and "manage" are never read as courses. */
    public static function routes(): void
    {
        Route::get('academy/team', [self::class, 'team'])->name('academy.team');
        Route::get('academy/manage', [self::class, 'index'])->name('academy.manage');
        Route::post('academy/manage/courses', [self::class, 'store'])->name('academy.manage.store');
        Route::post('academy/manage/build', [self::class, 'build'])->middleware('throttle:5,1')->name('academy.manage.build');
        Route::get('academy/manage/courses/{course}', [self::class, 'edit'])->whereNumber('course')->name('academy.manage.edit');
        Route::put('academy/manage/courses/{course}', [self::class, 'update'])->whereNumber('course')->name('academy.manage.update');
        Route::put('academy/manage/courses/{course}/status', [self::class, 'status'])->whereNumber('course')->name('academy.manage.status');
        Route::delete('academy/manage/courses/{course}', [self::class, 'destroy'])->whereNumber('course')->name('academy.manage.destroy');
        Route::post('academy/manage/courses/{course}/lessons', [self::class, 'storeLesson'])->whereNumber('course')->name('academy.manage.lessons.store');
        Route::put('academy/manage/lessons/{lesson}', [self::class, 'updateLesson'])->whereNumber('lesson')->name('academy.manage.lessons.update');
        Route::post('academy/manage/lessons/{lesson}/move', [self::class, 'moveLesson'])->whereNumber('lesson')->name('academy.manage.lessons.move');
        Route::delete('academy/manage/lessons/{lesson}', [self::class, 'destroyLesson'])->whereNumber('lesson')->name('academy.manage.lessons.destroy');
        Route::get('academy/manage/review', [self::class, 'review'])->name('academy.manage.review'); // Sprint 42.2
        Route::put('academy/manage/questions/{question}', [self::class, 'decide'])->whereNumber('question')->name('academy.manage.questions.decide');
        Route::post('academy/manage/lessons/{lesson}/more-questions', [self::class, 'moreQuestions'])->whereNumber('lesson')->middleware('throttle:5,1')->name('academy.manage.lessons.more');
    }

    public function team(): Response
    {
        $agency = $this->agency();

        return Inertia::render('academy/team', ['members' => $this->academy->team($agency), 'canAddCourses' => $agency->academy_own_courses]);
    }

    public function index(): Response
    {
        $agency = $this->agency(own: true);
        $courses = Course::query()->where('agency_id', $agency->id)->withCount('lessons')->orderBy('position')->orderBy('id')->get();

        return Inertia::render('academy/manage', [
            'courses' => $courses->map(fn (Course $c) => ['id' => $c->id, 'title' => $c->title, 'topic' => Course::TOPICS[$c->topic] ?? $c->topic,
                'status' => $c->status, 'ai_draft' => $c->ai_draft, 'lessons' => $c->lessons_count])->values(),
            'aiAvailable' => $this->builder->available(),
            'credits' => $this->credits->left($agency->id),
            'topics' => Course::TOPICS,
            'levels' => Course::LEVELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $agency = $this->agency(own: true);
        /** @var array{title: string, summary?: string|null, topic: string, level: string} $data */
        $data = $request->validate(CourseEditor::courseRules());
        $course = $this->editor->create($agency->id, $data, $this->me($request));

        return redirect(self::BASE.'/courses/'.$course->id)->with('status', 'Course created. Add its lessons, then publish.');
    }

    /** The AI builder for agencies: 1 AI credit per draft, given back if the AI can't write it. */
    public function build(Request $request): RedirectResponse
    {
        $agency = $this->agency(own: true);
        /** @var array{topic: string, subject: string, audience: string, level: string, lessons: int|string, notes?: string|null} $brief */
        $brief = $request->validate(CourseBuilder::rules());
        $me = $this->me($request);
        $reference = 'academy-build:'.$agency->id.':'.now()->getTimestampMs();
        if (! $this->credits->spend($agency->id, 'academy_builder', $me->id, $reference)) {
            throw ValidationException::withMessages(['ai' => 'Building a course needs 1 AI credit, and your agency has none left this month. Top up on the AI credits page.']);
        }
        try {
            $course = $this->builder->build($agency->id, $brief, $me);
        } catch (ValidationException $e) {
            $this->credits->giveBack($agency->id, $reference);
            throw $e;
        }
        BuildCourseExtras::dispatch($course->id); // scripts, questions and practice scenarios (Sprint 42.4); videos stay HQ-only

        return redirect(self::BASE.'/courses/'.$course->id)->with('status', 'The AI has drafted the course. Read and fix every lesson, then publish.');
    }

    public function edit(int $course): Response
    {
        $model = $this->ownCourse($course);
        $model->load(['lessons.questions' => fn ($q) => $q->where('status', 'live')]);

        return Inertia::render('academy/manage-course', [
            'aiAvailable' => $this->builder->available(),
            'reviewCount' => QuizQuestion::query()->where('status', 'review')->whereIn('lesson_id', $model->lessons->pluck('id'))->count(),
            'course' => $model->only(['id', 'title', 'summary', 'topic', 'level', 'status', 'ai_draft', 'slug']),
            'lessons' => $model->lessons->map(fn (Lesson $l) => [
                'id' => $l->id, 'title' => $l->title, 'body' => $l->body, 'minutes' => $l->minutes,
                'video_url' => VideoLink::watch($l->video_provider, $l->video_id),
                'questions' => $l->questions->map(fn (QuizQuestion $q) => $q->only(['id', 'question', 'options', 'answer', 'explanation', 'level']))->values(),
            ])->values(),
            'topics' => Course::TOPICS,
            'levels' => Course::LEVELS,
            'base' => self::BASE,
        ]);
    }

    public function update(Request $request, int $course): RedirectResponse
    {
        /** @var array{title: string, summary?: string|null, topic: string, level: string} $data */
        $data = $request->validate(CourseEditor::courseRules());
        $this->editor->update($this->ownCourse($course), $data, $this->me($request));

        return back()->with('status', 'Course saved.');
    }

    public function status(Request $request, int $course): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'published'])]]);
        $this->editor->setStatus($this->ownCourse($course), (string) $data['status'], $this->me($request));

        return back()->with('status', $data['status'] === 'published' ? 'Published. Your agents can see it now.' : 'Back to draft. Your agents can no longer see it.');
    }

    public function destroy(Request $request, int $course): RedirectResponse
    {
        $this->editor->delete($this->ownCourse($course), $this->me($request));

        return redirect(self::BASE)->with('status', 'Course deleted.');
    }

    public function storeLesson(Request $request, int $course): RedirectResponse
    {
        $data = $request->validate(CourseEditor::lessonRules());
        $this->editor->saveLesson($this->ownCourse($course), null, $data, $this->me($request));

        return back()->with('status', 'Lesson added.');
    }

    public function updateLesson(Request $request, int $lesson): RedirectResponse
    {
        $model = $this->ownLesson($lesson);
        $data = $request->validate(CourseEditor::lessonRules());
        $this->editor->saveLesson($model->course, $model, $data, $this->me($request));

        return back()->with('status', 'Lesson saved.');
    }

    public function moveLesson(Request $request, int $lesson): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->editor->moveLesson($this->ownLesson($lesson), $data['direction'] === 'up' ? -1 : 1);

        return back();
    }

    public function destroyLesson(Request $request, int $lesson): RedirectResponse
    {
        $this->editor->deleteLesson($this->ownLesson($lesson), $this->me($request));

        return back()->with('status', 'Lesson deleted.');
    }

    /** AI-written questions for the agency's own courses, waiting for the agency (Sprint 42.2). */
    public function review(): Response
    {
        $agency = $this->agency(own: true);

        return Inertia::render('admin/academy-review', [
            'area' => 'agency',
            'base' => self::BASE,
            'questions' => AdminAcademy::reviewList(QuizQuestion::query()->where('status', 'review')->whereHas('lesson.course', fn ($q) => $q->where('agency_id', $agency->id))),
        ]);
    }

    public function decide(Request $request, int $question): RedirectResponse
    {
        $agency = $this->agency(own: true);
        $model = QuizQuestion::query()->with('lesson.course')->findOrFail($question);
        abort_unless($model->lesson->course->agency_id === $agency->id, 404);
        $data = $request->validate(AdminAcademy::decisionRules());
        $this->editor->review($model, (string) $data['decision'], $data, $this->me($request));

        return back()->with('status', $data['decision'] === 'approve' ? 'Question approved.' : 'Question rejected.');
    }

    /** Six new questions for review, for 1 AI credit (given back if the AI writes none). */
    public function moreQuestions(Request $request, int $lesson): RedirectResponse
    {
        $model = $this->ownLesson($lesson);
        $agency = $this->agency(own: true);
        $me = $this->me($request);
        $reference = 'academy-questions:'.$model->id.':'.now()->getTimestampMs();
        if (! $this->credits->spend($agency->id, 'academy_builder', $me->id, $reference)) {
            throw ValidationException::withMessages(['ai' => 'Writing questions needs 1 AI credit, and your agency has none left this month.']);
        }
        $n = app(QuestionWriter::class)->write($model);
        if ($n === 0) {
            $this->credits->giveBack($agency->id, $reference);
        }

        return back()->with('status', $n > 0 ? "The AI wrote {$n} questions. Review them before your agents see them." : "The AI couldn't write questions just now, so no credit was used.");
    }

    /** The current agency, for principals and admins; with $own, only when HQ lets it add courses. */
    private function agency(bool $own = false): Agency
    {
        abort_unless($this->academy->enabled(), 404);
        abort_unless($this->current->role()?->canManageTeam() === true, 403);
        $agency = $this->current->get();
        abort_unless($agency instanceof Agency, 403);
        abort_if($own && ! $agency->academy_own_courses, 403, 'HQ hasn’t switched on agency courses for your agency.');

        return $agency;
    }

    private function ownCourse(int $id): Course
    {
        return Course::query()->where('agency_id', $this->agency(own: true)->id)->findOrFail($id);
    }

    private function ownLesson(int $id): Lesson
    {
        $agency = $this->agency(own: true);
        $lesson = Lesson::query()->with('course')->findOrFail($id);
        abort_unless($lesson->course->agency_id === $agency->id, 404);

        return $lesson;
    }

    private function me(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
