<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Jobs\WriteMoreQuestions;
use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\QuizQuestion;
use App\Domain\Academy\QuestionWriter;
use App\Domain\Academy\QuizEngine;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.2: adaptive quizzes that never repeat a correctly answered question, and AI questions under review. */
class AdaptiveQuizTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $agency = Agency::factory()->create();
        $this->agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $course = Course::query()->create(['agency_id' => null, 'title' => 'Bank', 'slug' => 'bank', 'topic' => 'selling', 'status' => 'published']);
        $this->lesson = $course->lessons()->create(['title' => 'Lesson', 'body' => 'Price with evidence.', 'minutes' => 4]);
        foreach ([1, 1, 1, 2, 2, 2, 3, 3, 3] as $i => $level) {
            $this->lesson->questions()->create(['question' => "Q{$i} level {$level}", 'options' => ['Right', 'Wrong'], 'answer' => 0, 'level' => $level, 'position' => $i]);
        }
        $this->lesson->questions()->create(['question' => 'AI draft', 'options' => ['Right', 'Wrong'], 'answer' => 0, 'level' => 1, 'status' => 'review', 'source' => 'ai']);
    }

    /** @return list<int> */
    private function open(): array
    {
        $this->actingAs($this->agent)->get("/agent/academy/bank/lessons/{$this->lesson->id}")->assertOk();

        return array_map('intval', (array) session("academy_quiz.{$this->lesson->id}"));
    }

    /** @param list<int> $ids */
    private function answer(array $ids, bool $right): void
    {
        $this->actingAs($this->agent)->post("/agent/academy/bank/lessons/{$this->lesson->id}/complete", ['answers' => array_fill_keys($ids, $right ? 0 : 1)]);
    }

    public function test_questions_get_harder_never_repeat_and_end_in_mastery(): void
    {
        Queue::fake();
        $first = $this->open();
        $levels = QuizQuestion::query()->whereIn('id', $first)->pluck('level')->unique()->values()->all();
        $this->assertSame([1], $levels); // starts easy
        $this->assertNotContains(QuizQuestion::query()->where('status', 'review')->value('id'), $first); // drafts never asked

        $this->answer($first, true);
        $this->assertSame(3, app(QuizEngine::class)->level($this->agent, $this->lesson)); // three right: up to hard

        $second = $this->open();
        $this->assertSame([], array_intersect($first, $second)); // never repeats a right answer
        $this->assertSame([3], QuizQuestion::query()->whereIn('id', $second)->pluck('level')->unique()->values()->all());

        $this->answer($second, false); // wrong: back down, and these can come back later
        $this->assertSame(1, app(QuizEngine::class)->level($this->agent, $this->lesson));
        $third = $this->open();
        $this->assertSame([2], QuizQuestion::query()->whereIn('id', $third)->pluck('level')->unique()->values()->all()); // unseen before seen
        $this->answer($third, true);

        $fourth = $this->open(); // only the three answered wrongly are left
        $this->assertEqualsCanonicalizing($second, $fourth);
        $this->answer($fourth, true);

        $this->actingAs($this->agent)->get("/agent/academy/bank/lessons/{$this->lesson->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mastered', true)->has('questions', 0));
        $this->assertTrue(app(QuizEngine::class)->mastered($this->agent, $this->lesson));
        $this->assertDatabaseCount('academy_answers', 12);
    }

    public function test_answers_only_count_for_the_questions_served(): void
    {
        $served = $this->open();
        $other = QuizQuestion::query()->where('status', 'live')->whereNotIn('id', $served)->value('id');
        $this->actingAs($this->agent)->post("/agent/academy/bank/lessons/{$this->lesson->id}/complete", ['answers' => [...array_fill_keys($served, 0), $other => 0]])
            ->assertSessionHas('academy_result', fn (array $r) => count($r['results']) === 3 && $r['results'][0]['question'] !== '');
        $this->assertDatabaseCount('academy_answers', 3);
        // Posting again without loading new questions doesn't count.
        $this->actingAs($this->agent)->post("/agent/academy/bank/lessons/{$this->lesson->id}/complete", ['answers' => [$other => 0]])->assertSessionHasErrors('answers');
    }

    public function test_the_ai_tops_up_low_banks_and_hq_reviews_before_anyone_sees_them(): void
    {
        Queue::fake();
        $this->app->instance(AiClient::class, new FakeAiClient);
        $this->answer($this->open(), true);
        $this->answer($this->open(), true);
        Queue::assertNothingPushed(); // plenty still unseen
        $this->open(); // this quiz uses the last three unseen questions
        Queue::assertPushed(WriteMoreQuestions::class, 1);
        app(QuizEngine::class)->serve($this->agent, $this->lesson);
        Queue::assertPushed(WriteMoreQuestions::class, 1); // at most once a day per lesson

        $ai = (new FakeAiClient)->push(json_encode(['questions' => [
            ['level' => 2, 'question' => 'A vendor wants to list far above the evidence. You...', 'options' => ['Show evidence and agree a review date', 'Agree', 'Leave', 'Argue'], 'answer' => 0, 'explanation' => 'Evidence and a plan.'],
            ['level' => 3, 'question' => 'Bad answer index', 'options' => ['A', 'B'], 'answer' => 7],
            ['level' => 1, 'question' => 'Q0 level 1', 'options' => ['A', 'B'], 'answer' => 0], // a duplicate
            ['level' => 1, 'question' => 'Call 0412 345 678?', 'options' => ['Yes', 'No'], 'answer' => 0],
        ]]));
        $this->app->instance(AiClient::class, $ai);
        $this->assertSame(1, app(QuestionWriter::class)->write($this->lesson));
        $new = QuizQuestion::query()->where('source', 'ai')->where('level', 2)->sole();
        $this->assertSame('review', $new->status);

        $hq = User::factory()->superAdmin()->withTwoFactor()->create();
        $as = fn () => $this->actingAs($hq)->withSession(['auth.password_confirmed_at' => time()]);
        $as()->get('/admin/academy')->assertInertia(fn (AssertableInertia $page) => $page->where('reviewCount', 2));
        $as()->get('/admin/academy/review')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/academy-review')->has('questions', 2));
        $as()->put("/admin/academy/questions/{$new->id}", ['decision' => 'approve', 'question' => 'A vendor wants to list well above the evidence. You…', 'level' => 3])->assertSessionHasNoErrors();
        $new->refresh();
        $this->assertSame(['live', 3], [$new->status, $new->level]);
        $draft = QuizQuestion::query()->where('question', 'AI draft')->sole();
        $as()->put("/admin/academy/questions/{$draft->id}", ['decision' => 'reject'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $draft->refresh()->status);
    }

    public function test_editing_a_lesson_keeps_question_ids_and_levels(): void
    {
        $hq = User::factory()->superAdmin()->withTwoFactor()->create();
        $keep = QuizQuestion::query()->where('question', 'Q0 level 1')->sole();
        $this->actingAs($hq)->withSession(['auth.password_confirmed_at' => time()])->put("/admin/academy/lessons/{$this->lesson->id}", [
            'title' => 'Lesson', 'body' => 'x', 'minutes' => 4,
            'questions' => [['id' => $keep->id, 'question' => 'Q0 reworded', 'options' => ['Right', 'Wrong'], 'answer' => 0, 'level' => 2], ['question' => 'New one', 'options' => ['A', 'B'], 'answer' => 1, 'level' => 3]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Q0 reworded', 2], [$keep->refresh()->question, $keep->level]);
        $this->assertSame(2, $this->lesson->liveQuestions()->count());
        $this->assertSame(1, $this->lesson->questions()->where('status', 'review')->count()); // drafts untouched
    }
}
