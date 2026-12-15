<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Academy\CourseBuilder;
use App\Domain\Academy\CourseEditor;
use App\Domain\Academy\Jobs\BuildCourseExtras;
use App\Domain\Academy\Jobs\WriteLibraryScripts;
use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\CourseScenario;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\LessonProgress;
use App\Domain\Academy\Models\QuizQuestion;
use App\Domain\Academy\Models\VideoLink;
use App\Domain\Academy\QuestionWriter;
use App\Domain\Academy\ScenarioWriter;
use App\Domain\Academy\Video\HeyGen;
use App\Domain\Academy\Video\LessonVideos;
use App\Domain\Academy\Video\ScriptWriter;
use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** HQ: the Academy's common courses (Sprint 41.1). */
class AcademyController extends Controller
{
    public function __construct(private readonly CourseEditor $editor, private readonly Settings $settings, private readonly CourseBuilder $builder) {}

    public static function routes(): void
    {
        Route::get('academy', [self::class, 'index'])->name('academy.index');
        Route::put('academy/settings', [self::class, 'settings'])->name('academy.settings');
        Route::put('academy/agencies/{agency}', [self::class, 'agency'])->whereNumber('agency')->name('academy.agency'); // Sprint 41.4
        Route::post('academy/courses', [self::class, 'store'])->name('academy.courses.store');
        Route::post('academy/build', [self::class, 'build'])->middleware('throttle:10,1')->name('academy.build'); // AI course builder (Sprint 41.2)
        Route::get('academy/courses/{course}', [self::class, 'edit'])->whereNumber('course')->name('academy.courses.edit');
        Route::put('academy/courses/{course}', [self::class, 'update'])->whereNumber('course')->name('academy.courses.update');
        Route::put('academy/courses/{course}/status', [self::class, 'status'])->whereNumber('course')->name('academy.courses.status');
        Route::delete('academy/courses/{course}', [self::class, 'destroy'])->whereNumber('course')->name('academy.courses.destroy');
        Route::post('academy/courses/{course}/lessons', [self::class, 'storeLesson'])->whereNumber('course')->name('academy.lessons.store');
        Route::put('academy/lessons/{lesson}', [self::class, 'updateLesson'])->whereNumber('lesson')->name('academy.lessons.update');
        Route::post('academy/lessons/{lesson}/move', [self::class, 'moveLesson'])->whereNumber('lesson')->name('academy.lessons.move');
        Route::delete('academy/lessons/{lesson}', [self::class, 'destroyLesson'])->whereNumber('lesson')->name('academy.lessons.destroy');
        // Sprint 42.4: the presenter, scripts and HeyGen videos.
        Route::get('academy/presenter', [self::class, 'presenter'])->name('academy.presenter');
        Route::put('academy/presenter', [self::class, 'savePresenter'])->name('academy.presenter.save');
        Route::post('academy/lessons/{lesson}/script', [self::class, 'script'])->whereNumber('lesson')->middleware('throttle:20,1')->name('academy.lessons.script');
        Route::post('academy/lessons/{lesson}/video', [self::class, 'video'])->whereNumber('lesson')->middleware('throttle:30,1')->name('academy.lessons.video');
        // Sprint 42.5: the starter video library.
        Route::get('academy/library', [self::class, 'library'])->name('academy.library');
        Route::post('academy/library/scripts', [self::class, 'libraryScripts'])->middleware('throttle:3,1')->name('academy.library.scripts');
        Route::put('academy/courses/{course}/sign-off', [self::class, 'signOff'])->whereNumber('course')->name('academy.courses.sign-off');
        Route::post('academy/courses/{course}/scenarios', [self::class, 'writeScenarios'])->whereNumber('course')->middleware('throttle:10,1')->name('academy.courses.scenarios');
        Route::delete('academy/scenarios/{scenario}', [self::class, 'deleteScenario'])->whereNumber('scenario')->name('academy.scenarios.destroy');
        Route::post('academy/courses/{course}/videos', [self::class, 'courseVideos'])->whereNumber('course')->middleware('throttle:10,1')->name('academy.courses.videos');
        // Sprint 42.2: the question bank and its review list.
        Route::get('academy/review', [self::class, 'review'])->name('academy.review');
        Route::put('academy/questions/{question}', [self::class, 'decide'])->whereNumber('question')->name('academy.questions.decide');
        Route::post('academy/lessons/{lesson}/more-questions', [self::class, 'moreQuestions'])->whereNumber('lesson')->middleware('throttle:10,1')->name('academy.lessons.more');
    }

    public function index(): Response
    {
        $courses = Course::query()->whereNull('agency_id')->withCount('lessons')->orderBy('position')->orderBy('id')->get();
        $learners = LessonProgress::query()->join('academy_lessons', 'academy_lessons.id', '=', 'academy_progress.lesson_id')
            ->whereNotNull('completed_at')->selectRaw('academy_lessons.course_id, count(distinct academy_progress.user_id) as n')
            ->groupBy('academy_lessons.course_id')->pluck('n', 'course_id');

        return Inertia::render('admin/academy', [
            'enabled' => (bool) $this->settings->get('academy.enabled', true),
            'coachOn' => (bool) $this->settings->get('coach.enabled', true),
            'recognitionOn' => (bool) $this->settings->get('recognition.enabled', true),
            'courses' => $courses->map(fn (Course $c) => [
                'id' => $c->id, 'title' => $c->title, 'topic' => Course::TOPICS[$c->topic] ?? $c->topic, 'level' => Course::LEVELS[$c->level] ?? $c->level,
                'status' => $c->status, 'ai_draft' => $c->ai_draft, 'lessons' => $c->lessons_count, 'learners' => (int) ($learners[$c->id] ?? 0),
            ])->values(),
            'agencyCourses' => Course::query()->whereNotNull('agency_id')->count(),
            'aiAvailable' => $this->builder->available(),
            'videosReady' => app(LessonVideos::class)->ready(),
            'reviewCount' => QuizQuestion::query()->where('status', 'review')->whereHas('lesson.course', fn ($q) => $q->whereNull('agency_id'))->count(),
            'ownCourses' => Agency::query()->where('academy_own_courses', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Agency $a) => ['id' => $a->id, 'name' => $a->name, 'courses' => Course::query()->where('agency_id', $a->id)->count()])->values(),
            'agencies' => Agency::query()->where('academy_own_courses', false)->orderBy('name')->limit(1000)->get(['id', 'name'])->map(fn (Agency $a) => ['id' => $a->id, 'name' => $a->name])->values(),
            'topics' => Course::TOPICS,
            'levels' => Course::LEVELS,
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['sometimes', 'boolean'], 'coach' => ['sometimes', 'boolean'], 'recognition' => ['sometimes', 'boolean']]);
        if (array_key_exists('recognition', $data)) { // fortnightly recognition for everyone (Sprint 42.7)
            $this->settings->set('recognition.enabled', (bool) $data['recognition']);

            return back()->with('status', $data['recognition'] ? 'Fortnightly recognition is on for every agency.' : 'Fortnightly recognition is off for everyone.');
        }
        if (array_key_exists('coach', $data)) { // the daily coach for everyone (Sprint 42.6)
            $this->settings->set('coach.enabled', (bool) $data['coach']);

            return back()->with('status', $data['coach'] ? 'The daily coach is on for every agency.' : 'The daily coach is off for everyone.');
        }
        abort_unless(array_key_exists('enabled', $data), 422);
        $this->settings->set('academy.enabled', (bool) $data['enabled']);

        return back()->with('status', $data['enabled'] ? 'The Academy is on for every agency.' : 'The Academy is off.');
    }

    /** Let an agency add its own courses for its agents, or stop it (its courses are hidden, not deleted). */
    public function agency(Request $request, int $agency, AuditLogger $audit): RedirectResponse
    {
        $model = Agency::query()->findOrFail($agency);
        $data = $request->validate(['own_courses' => ['required', 'boolean']]);
        $old = $model->academy_own_courses;
        $model->forceFill(['academy_own_courses' => (bool) $data['own_courses']])->save();
        if (! $data['own_courses']) {
            Course::query()->where('agency_id', $model->id)->where('status', 'published')->update(['status' => 'draft']);
        }
        $audit->log('academy.agency_courses_switched', $model, ['academy_own_courses' => $old], ['academy_own_courses' => (bool) $data['own_courses']], $this->me($request));

        return back()->with('status', $data['own_courses'] ? "{$model->name} can now add its own courses." : "{$model->name} can no longer add courses. Its courses are back to draft.");
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var array{title: string, summary?: string|null, topic: string, level: string} $data */
        $data = $request->validate(CourseEditor::courseRules());
        $course = $this->editor->create(null, $data, $this->me($request));

        return redirect()->route('admin.academy.courses.edit', $course->id)->with('status', 'Course created. Add its lessons, then publish.');
    }

    /** The AI drafts a whole course; HQ reviews it before publishing (Sprint 41.2). HQ's own use is not charged. */
    public function build(Request $request): RedirectResponse
    {
        /** @var array{topic: string, subject: string, audience: string, level: string, lessons: int|string, notes?: string|null, make_videos?: bool|null} $brief */
        $brief = $request->validate([...CourseBuilder::rules(), 'make_videos' => ['nullable', 'boolean']]);
        $course = $this->builder->build(null, $brief, $this->me($request));
        // Sprint 42.4: scripts, question banks, practice scenarios (and videos if asked) in the background.
        BuildCourseExtras::dispatch($course->id, (bool) ($brief['make_videos'] ?? false));

        return redirect()->route('admin.academy.courses.edit', $course->id)->with('status', 'The AI has drafted the course. It is now writing the video scripts, quiz questions and practice scenarios. Read and fix everything, then publish.');
    }

    public function edit(int $course): Response
    {
        $model = $this->hqCourse($course);
        $model->load(['lessons.questions' => fn ($q) => $q->where('status', 'live')]);

        return Inertia::render('admin/academy-course', [
            'aiAvailable' => app(QuestionWriter::class)->available(),
            'videos' => $this->videoState($model),
            'building' => Cache::get(BuildCourseExtras::progressKey($model->id)),
            'scenarios' => $model->scenarios()->get(['id', 'label', 'role', 'blurb'])->toArray(),
            'reviewCount' => QuizQuestion::query()->where('status', 'review')->whereIn('lesson_id', $model->lessons->pluck('id'))->count(),
            'course' => [...$model->only(['id', 'title', 'summary', 'topic', 'level', 'status', 'ai_draft', 'slug'])],
            'lessons' => $model->lessons->map(fn (Lesson $l) => [
                'id' => $l->id, 'title' => $l->title, 'body' => $l->body, 'minutes' => $l->minutes,
                'video_url' => VideoLink::watch($l->video_provider, $l->video_id),
                'script' => $l->script, 'video_status' => $l->video_status, 'video_error' => $l->video_error, 'player' => $l->player(),
                'questions' => $l->questions->map(fn (QuizQuestion $q) => $q->only(['id', 'question', 'options', 'answer', 'explanation', 'level']))->values(),
            ])->values(),
            'topics' => Course::TOPICS,
            'levels' => Course::LEVELS,
            'base' => '/admin/academy',
        ]);
    }

    public function update(Request $request, int $course): RedirectResponse
    {
        /** @var array{title: string, summary?: string|null, topic: string, level: string} $data */
        $data = $request->validate(CourseEditor::courseRules());
        $this->editor->update($this->hqCourse($course), $data, $this->me($request));

        return back()->with('status', 'Course saved.');
    }

    public function status(Request $request, int $course): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'published'])]]);
        $this->editor->setStatus($this->hqCourse($course), (string) $data['status'], $this->me($request));

        return back()->with('status', $data['status'] === 'published' ? 'Published. Agents can see it now.' : 'Back to draft. Agents can no longer see it.');
    }

    public function destroy(Request $request, int $course): RedirectResponse
    {
        $this->editor->delete($this->hqCourse($course), $this->me($request));

        return redirect()->route('admin.academy.index')->with('status', 'Course deleted.');
    }

    public function storeLesson(Request $request, int $course): RedirectResponse
    {
        $data = $request->validate(CourseEditor::lessonRules());
        $this->editor->saveLesson($this->hqCourse($course), null, $data, $this->me($request));

        return back()->with('status', 'Lesson added.');
    }

    public function updateLesson(Request $request, int $lesson): RedirectResponse
    {
        $model = $this->hqLesson($lesson);
        $data = $request->validate(CourseEditor::lessonRules());
        $this->editor->saveLesson($model->course, $model, $data, $this->me($request));

        return back()->with('status', 'Lesson saved.');
    }

    public function moveLesson(Request $request, int $lesson): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->editor->moveLesson($this->hqLesson($lesson), $data['direction'] === 'up' ? -1 : 1);

        return back();
    }

    public function destroyLesson(Request $request, int $lesson): RedirectResponse
    {
        $this->editor->deleteLesson($this->hqLesson($lesson), $this->me($request));

        return back()->with('status', 'Lesson deleted.');
    }

    /** Choose the presenter and voice for every Academy video (Sprint 42.4). */
    public function presenter(HeyGen $heygen, LessonVideos $videos): Response
    {
        $avatars = [];
        $voices = [];
        $error = null;
        if ($heygen->available()) {
            try {
                $avatars = $heygen->avatars();
                $voices = $heygen->voices();
            } catch (Throwable $e) {
                $error = 'HeyGen did not answer: '.mb_substr($e->getMessage(), 0, 160);
            }
        }

        return Inertia::render('admin/academy-presenter', [
            'connected' => $heygen->available(), 'error' => $error, 'current' => $videos->presenter(),
            'avatars' => $avatars, 'voices' => $voices, 'costPerMinute' => (float) config('academy.heygen.cost_per_minute'),
        ]);
    }

    public function savePresenter(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'avatar_id' => ['required', 'string', 'max:120'], 'voice_id' => ['required', 'string', 'max:120'],
            'avatar_name' => ['nullable', 'string', 'max:120'], 'voice_name' => ['nullable', 'string', 'max:120'], 'image' => ['nullable', 'url', 'max:500'],
        ]);
        $this->settings->set('academy.presenter', $data);
        $audit->log('academy.presenter_chosen', null, [], ['avatar' => $data['avatar_name'] ?? $data['avatar_id'], 'voice' => $data['voice_name'] ?? $data['voice_id']], $this->me($request));

        return back()->with('status', 'Presenter saved. New videos will use this presenter and voice.');
    }

    /** The AI drafts a lesson's video script; it isn't saved until the lesson is. */
    public function script(int $lesson, ScriptWriter $writer): JsonResponse
    {
        $script = $writer->write($this->hqLesson($lesson));
        if ($script === null) {
            throw ValidationException::withMessages(['script' => "The AI couldn't write a script just now. Please try again."]);
        }

        return response()->json(['script' => $script, 'minutes' => ScriptWriter::minutes($script)]);
    }

    public function video(int $lesson, LessonVideos $videos): RedirectResponse
    {
        $model = $this->hqLesson($lesson);
        $videos->queue($model);

        return back()->with('status', "Making the video for \"{$model->title}\". It usually takes a few minutes.");
    }

    /** The starter library board (Sprint 42.5). */
    public function library(LessonVideos $videos, ScriptWriter $writer): Response
    {
        $courses = Course::query()->whereNull('agency_id')->whereNotNull('starter_key')->with('lessons')->orderBy('position')->get();
        $rate = (float) config('academy.heygen.cost_per_minute');

        return Inertia::render('admin/academy-library', [
            'courses' => $courses->map(function (Course $c) use ($rate): array {
                $minutes = round($c->lessons->sum(fn (Lesson $l) => ScriptWriter::minutes($l->script)), 1);

                return [
                    'id' => $c->id, 'title' => $c->title, 'lessons' => $c->lessons->count(),
                    'scripts' => $c->lessons->filter(fn (Lesson $l) => filled($l->script))->count(),
                    'ready' => $c->lessons->where('video_status', 'ready')->count(),
                    'making' => $c->lessons->whereIn('video_status', ['queued', 'rendering'])->count(),
                    'failed' => $c->lessons->where('video_status', 'failed')->count(),
                    'minutes' => $minutes, 'cost' => round($minutes * $rate, 2),
                    'reviewed_by' => $c->reviewed_by, 'reviewed_at' => $c->reviewed_at?->timezone('Australia/Sydney')->format('j M Y'),
                    'checked_on' => $c->checked_on?->format('j M Y'),
                ];
            })->values(),
            'videosReady' => $videos->ready(), 'scriptAi' => $writer->available(),
            'progress' => Cache::get(WriteLibraryScripts::PROGRESS),
        ]);
    }

    public function libraryScripts(): RedirectResponse
    {
        WriteLibraryScripts::dispatch();

        return back()->with('status', 'Writing scripts for every starter lesson that has none. Refresh in a few minutes; read and edit them in each course.');
    }

    /** "Checked by" a person, before videos are made; changing the course clears it. */
    public function signOff(Request $request, int $course, AuditLogger $audit): RedirectResponse
    {
        $model = $this->hqCourse($course);
        $data = $request->validate(['reviewed_by' => ['required', 'string', 'max:120']]);
        $model->forceFill(['reviewed_by' => trim((string) $data['reviewed_by']), 'reviewed_at' => now()])->save();
        $audit->log('academy.course_signed_off', $model, [], ['reviewed_by' => $model->reviewed_by], $this->me($request));

        return back()->with('status', "\"{$model->title}\" signed off. Its videos can be made now.");
    }

    /** The AI writes three practice scenarios for the course. */
    public function writeScenarios(int $course, ScenarioWriter $writer): RedirectResponse
    {
        $n = $writer->write($this->hqCourse($course));

        return back()->with('status', $n > 0 ? "Added {$n} practice scenarios." : "The AI couldn't write scenarios just now. Please try again.");
    }

    public function deleteScenario(int $scenario): RedirectResponse
    {
        $model = CourseScenario::query()->with('course')->findOrFail($scenario);
        abort_unless($model->course->agency_id === null, 404);
        $model->delete();

        return back()->with('status', 'Scenario removed.');
    }

    /** Every lesson with a script and no finished video. */
    public function courseVideos(int $course, LessonVideos $videos): RedirectResponse
    {
        $model = $this->hqCourse($course);
        if ($model->needsSignOff()) {
            throw ValidationException::withMessages(['video' => "Sign off \"{$model->title}\" in the video library before making its videos."]);
        }
        $todo = $model->lessons()->whereNotNull('script')->where(fn ($q) => $q->whereNull('video_status')->orWhereIn('video_status', ['failed']))->get();
        foreach ($todo as $l) {
            $videos->queue($l);
        }

        return back()->with('status', $todo->isEmpty() ? 'Every lesson with a script already has a video or is being made.' : "Making {$todo->count()} videos. They appear on each lesson when they're ready.");
    }

    /** @return array<string, mixed> */
    private function videoState(Course $course): array
    {
        $videos = app(LessonVideos::class);
        $todo = $course->lessons->filter(fn (Lesson $l) => filled($l->script) && ! in_array($l->video_status, ['ready', 'queued', 'rendering'], true));

        return ['ready' => $videos->ready(), 'connected' => app(HeyGen::class)->available(), 'presenter' => $videos->presenter(),
            'estimate' => $videos->estimate($todo), 'scriptAi' => app(ScriptWriter::class)->available()];
    }

    /** AI-written questions waiting for HQ (Sprint 42.2). */
    public function review(): Response
    {
        return Inertia::render('admin/academy-review', [
            'base' => '/admin/academy',
            'questions' => self::reviewList(QuizQuestion::query()->where('status', 'review')->whereHas('lesson.course', fn ($q) => $q->whereNull('agency_id'))),
        ]);
    }

    public function decide(Request $request, int $question): RedirectResponse
    {
        $model = QuizQuestion::query()->with('lesson.course')->findOrFail($question);
        abort_unless($model->lesson->course->agency_id === null, 404);
        $data = $request->validate(self::decisionRules());
        $this->editor->review($model, (string) $data['decision'], $data, $this->me($request));

        return back()->with('status', $data['decision'] === 'approve' ? 'Question approved. It can now be asked.' : 'Question rejected.');
    }

    public function moreQuestions(Request $request, int $lesson): RedirectResponse
    {
        $data = $request->validate(['level' => ['nullable', 'integer', 'min:1', 'max:3']]);
        $model = $this->hqLesson($lesson);
        $n = app(QuestionWriter::class)->write($model, isset($data['level']) ? [(int) $data['level'] => 5] : [1 => 2, 2 => 2, 3 => 2]);

        return back()->with('status', $n > 0 ? "The AI wrote {$n} questions. Review them before they go live." : "The AI couldn't write questions just now. Please try again.");
    }

    /** @return array<string, mixed> */
    public static function decisionRules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'question' => ['sometimes', 'string', 'max:300'],
            'options' => ['sometimes', 'array', 'min:2', 'max:5'],
            'options.*' => ['required', 'string', 'max:200'],
            'answer' => ['sometimes', 'integer', 'min:0'],
            'explanation' => ['sometimes', 'nullable', 'string', 'max:400'],
            'level' => ['sometimes', 'integer', 'min:1', 'max:3'],
        ];
    }

    /**
     * @param  Builder<QuizQuestion>  $query
     * @return list<array<string, mixed>>
     */
    public static function reviewList(Builder $query): array
    {
        return array_values($query->with('lesson.course')->orderBy('id')->limit(200)->get()->map(fn (QuizQuestion $q) => [
            'id' => $q->id, 'question' => $q->question, 'options' => $q->options, 'answer' => $q->answer, 'explanation' => $q->explanation, 'level' => $q->level,
            'lesson' => $q->lesson->title, 'course' => $q->lesson->course->title, 'course_id' => $q->lesson->course_id,
        ])->all());
    }

    private function hqCourse(int $id): Course
    {
        return Course::query()->whereNull('agency_id')->findOrFail($id);
    }

    private function hqLesson(int $id): Lesson
    {
        $lesson = Lesson::query()->with('course')->findOrFail($id);
        abort_unless($lesson->course->agency_id === null, 404);

        return $lesson;
    }

    private function me(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
