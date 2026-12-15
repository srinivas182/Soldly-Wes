<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\LessonProgress;
use App\Domain\Academy\Models\VideoLink;
use App\Domain\Academy\StarterCourses;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 41.1: HQ courses, lessons with YouTube/Vimeo, quizzes and progress. */
class AcademyCoursesTest extends TestCase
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

    public function test_only_youtube_and_vimeo_links_are_accepted_and_embedded_privately(): void
    {
        $this->assertSame(['provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'], VideoLink::parse('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'));
        $this->assertSame(['provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'], VideoLink::parse('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame(['provider' => 'vimeo', 'id' => '76979871'], VideoLink::parse('https://vimeo.com/76979871'));
        $this->assertNull(VideoLink::parse('https://evil.example/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(VideoLink::parse('javascript:alert(1)'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0', VideoLink::embed('youtube', 'dQw4w9WgXcQ'));
        $this->assertSame('https://player.vimeo.com/video/76979871?dnt=1', VideoLink::embed('vimeo', '76979871'));
    }

    public function test_starter_courses_install_once_and_are_on_for_every_agency(): void
    {
        $this->assertSame(7, app(StarterCourses::class)->install());
        $this->assertSame(35, Lesson::query()->count());
        $this->assertSame(0, app(StarterCourses::class)->install());
        $this->artisan('soldly:academy:starter')->assertSuccessful();

        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agent/academy')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('academy/index')->where('enabled', true)->has('courses', 7)->where('courses.0.percent', 0));
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $this->actingAs($principal)->get('/agency/academy')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('courses', 7));
    }

    public function test_hq_builds_a_course_and_an_agent_passes_its_quiz(): void
    {
        $this->hq()->post('/admin/academy/courses', ['title' => 'Auction day', 'summary' => 'Run a calm auction.', 'topic' => 'negotiation', 'level' => 'advanced'])
            ->assertRedirect();
        $course = Course::query()->where('slug', 'auction-day')->sole();
        $this->assertNull($course->agency_id);

        // Can't publish an empty course; bad video links are refused.
        $this->hq()->put("/admin/academy/courses/{$course->id}/status", ['status' => 'published'])->assertSessionHasErrors('status');
        $lesson = ['title' => 'Opening the auction', 'body' => "Welcome everyone.\n\n- Explain the rules", 'minutes' => 6, 'video_url' => 'https://example.com/x', 'questions' => []];
        $this->hq()->post("/admin/academy/courses/{$course->id}/lessons", $lesson)->assertSessionHasErrors('video_url');

        $lesson['video_url'] = 'https://youtu.be/dQw4w9WgXcQ';
        $lesson['questions'] = [
            ['question' => 'Who sets the reserve?', 'options' => ['The agent', 'The vendor'], 'answer' => 1, 'explanation' => 'The vendor decides.'],
            ['question' => 'Bids must be…', 'options' => ['Clear', 'Secret'], 'answer' => 0],
        ];
        $this->hq()->post("/admin/academy/courses/{$course->id}/lessons", $lesson)->assertSessionHasNoErrors();
        $this->hq()->put("/admin/academy/courses/{$course->id}/status", ['status' => 'published'])->assertSessionHasNoErrors();
        $item = $course->lessons()->sole();

        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get("/agent/academy/auction-day/lessons/{$item->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lesson.embed', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
            ->has('questions', 2)->missing('questions.0.answer')); // answers are never sent first

        $q = $item->questions()->pluck('id')->all();
        $this->actingAs($agent)->post("/agent/academy/auction-day/lessons/{$item->id}/complete", ['answers' => [$q[0] => 0, $q[1] => 0]])
            ->assertSessionHas('academy_result', fn (array $r) => $r['score'] === 50 && $r['passed'] === false);
        $this->assertNull(LessonProgress::query()->where('user_id', $agent->id)->sole()->completed_at);

        // Next time only the question answered wrongly comes back (Sprint 42.2: right answers never repeat).
        $this->actingAs($agent)->get("/agent/academy/auction-day/lessons/{$item->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->has('questions', 1)->where('questions.0.id', $q[0]));
        $this->actingAs($agent)->post("/agent/academy/auction-day/lessons/{$item->id}/complete", ['answers' => [$q[0] => 1]])
            ->assertSessionHas('academy_result', fn (array $r) => $r['score'] === 100 && $r['passed'] === true);
        $row = LessonProgress::query()->where('user_id', $agent->id)->sole();
        $this->assertNotNull($row->completed_at);
        $this->assertSame(2, $row->attempts);
        $this->assertSame($agency->id, $row->agency_id);

        $this->actingAs($agent)->get('/agent/academy')->assertInertia(fn (AssertableInertia $page) => $page->where('courses.0.percent', 100));
    }

    public function test_drafts_and_other_agencies_courses_stay_hidden_and_the_switch_turns_it_off(): void
    {
        $agency = Agency::factory()->create();
        $other = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        Course::query()->create(['agency_id' => null, 'title' => 'Draft', 'slug' => 'draft', 'topic' => 'selling', 'status' => 'draft']);
        $theirs = Course::query()->create(['agency_id' => $other->id, 'title' => 'Theirs', 'slug' => 'theirs', 'topic' => 'selling', 'status' => 'published']);
        $theirs->lessons()->create(['title' => 'Secret', 'minutes' => 3]);
        $ours = Course::query()->create(['agency_id' => $agency->id, 'title' => 'Ours', 'slug' => 'ours', 'topic' => 'selling', 'status' => 'published']);
        $ours->lessons()->create(['title' => 'Hello', 'minutes' => 3]);

        $this->actingAs($agent)->get('/agent/academy')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('courses', 1)->where('courses.0.title', 'Ours')->where('courses.0.from_agency', true));
        $this->actingAs($agent)->get('/agent/academy/theirs')->assertNotFound();
        $this->actingAs($agent)->get('/agent/academy/draft')->assertNotFound();

        // HQ can't edit an agency's course through HQ's editor.
        $this->hq()->get("/admin/academy/courses/{$ours->id}")->assertNotFound();

        $this->hq()->put('/admin/academy/settings', ['enabled' => false])->assertSessionHasNoErrors();
        $this->actingAs($agent)->get('/agent/academy')->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', false)->has('courses', 0));
        $this->actingAs($agent)->get('/agent/academy/ours')->assertNotFound();
    }

    public function test_hq_reorders_and_deletes_lessons(): void
    {
        $course = Course::query()->create(['agency_id' => null, 'title' => 'C', 'slug' => 'c', 'topic' => 'market', 'status' => 'published']);
        $a = $course->lessons()->create(['title' => 'A', 'minutes' => 3, 'position' => 0]);
        $b = $course->lessons()->create(['title' => 'B', 'minutes' => 3, 'position' => 1]);
        $this->hq()->post("/admin/academy/lessons/{$b->id}/move", ['direction' => 'up']);
        $this->assertSame(['B', 'A'], $course->lessons()->pluck('title')->all());
        $this->hq()->get('/admin/academy')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/academy')->has('courses', 1));

        $this->hq()->delete("/admin/academy/lessons/{$a->id}");
        $this->hq()->delete("/admin/academy/lessons/{$b->id}");
        $this->assertSame('draft', $course->refresh()->status); // no lessons left: back to draft
    }
}
