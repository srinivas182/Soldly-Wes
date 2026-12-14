<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 41.2: the AI course builder drafts; HQ reviews and publishes. */
class CourseBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function hq(): self
    {
        return $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    /** @return array<string, mixed> */
    private function brief(): array
    {
        return ['topic' => 'negotiation', 'subject' => 'Handling the commission objection', 'audience' => 'new', 'level' => 'core', 'lessons' => 3, 'notes' => 'Keep it friendly.'];
    }

    public function test_the_ai_drafts_a_course_that_stays_a_draft_until_hq_publishes(): void
    {
        $ai = new FakeAiClient;
        $ai->push('Here you go: '.json_encode([
            'title' => 'The commission conversation',
            'summary' => 'Explain your fee with confidence.',
            'lessons' => [
                ['title' => 'Why vendors ask', 'minutes' => 6, 'body' => "Vendors want value.\n\n\n\nCall 0412 345 678 or visit https://example.com for more.", 'quiz' => [
                    ['question' => 'What do vendors want?', 'options' => ['Value', 'Nothing', 'A gift'], 'answer' => 0, 'explanation' => 'Value matters.'],
                    ['question' => 'Broken', 'options' => ['A', 'B'], 'answer' => 5],
                ]],
                ['title' => 'Answering it', 'minutes' => 99, 'body' => 'Explain the result you will get.', 'quiz' => []],
                ['title' => '', 'body' => 'No title, dropped'],
            ],
        ]));
        $this->app->instance(AiClient::class, $ai);

        $this->hq()->get('/admin/academy')->assertInertia(fn (AssertableInertia $page) => $page->where('aiAvailable', true));
        $this->hq()->post('/admin/academy/build', $this->brief())->assertRedirect()->assertSessionHasNoErrors();

        $course = Course::query()->sole();
        $this->assertNull($course->agency_id);
        $this->assertSame('draft', $course->status);
        $this->assertTrue($course->ai_draft);
        $this->assertSame('The commission conversation', $course->title);
        $lessons = $course->lessons;
        $this->assertCount(2, $lessons);
        $this->assertStringNotContainsString('0412', (string) $lessons[0]->body);
        $this->assertStringNotContainsString('example.com', (string) $lessons[0]->body);
        $this->assertStringNotContainsString("\n\n\n", (string) $lessons[0]->body);
        $this->assertSame(1, $lessons[0]->questions()->count()); // the broken question was dropped
        $this->assertSame(30, $lessons[1]->minutes);
        $this->assertStringContainsString('Australian real estate', $ai->calls[0]['system']);
        $this->assertStringContainsString('Handling the commission objection', $ai->calls[0]['content'][0]['text']);

        // Editing a lesson clears the "AI draft" mark; publishing makes it visible.
        $this->hq()->put("/admin/academy/lessons/{$lessons[0]->id}", ['title' => 'Why vendors ask', 'body' => 'Checked.', 'minutes' => 6, 'questions' => []])->assertSessionHasNoErrors();
        $this->assertFalse($course->refresh()->ai_draft);
        $this->hq()->put("/admin/academy/courses/{$course->id}/status", ['status' => 'published'])->assertSessionHasNoErrors();
    }

    public function test_an_unreadable_reply_or_no_ai_gives_a_plain_error(): void
    {
        $this->app->instance(AiClient::class, (new FakeAiClient)->push('Sorry, I cannot help.'));
        $this->hq()->post('/admin/academy/build', $this->brief())->assertSessionHasErrors('ai');
        $this->assertSame(0, Course::query()->count());

        $this->app->instance(AiClient::class, new NoAiClient);
        $this->hq()->post('/admin/academy/build', $this->brief())->assertSessionHasErrors('ai');
        $this->hq()->post('/admin/academy/build', [...$this->brief(), 'lessons' => 20])->assertSessionHasErrors('lessons');
    }
}
