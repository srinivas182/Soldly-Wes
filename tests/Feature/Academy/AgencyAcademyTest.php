<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Academy;
use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\SimSession;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Ai\FakeAiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 41.4: team progress, certificates, and agency courses when HQ allows. */
class AgencyAcademyTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam']);
    }

    private function hq(): self
    {
        return $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function lesson(?int $agencyId, string $slug): Course
    {
        $course = Course::query()->create(['agency_id' => $agencyId, 'title' => ucfirst($slug), 'slug' => $slug, 'topic' => 'selling', 'status' => 'published']);
        $course->lessons()->create(['title' => 'One', 'minutes' => 3]);

        return $course;
    }

    public function test_principals_see_team_progress_and_agents_get_a_certificate(): void
    {
        $course = $this->lesson(null, 'vendor-care');
        $this->actingAs($this->agent)->get('/agent/academy/vendor-care/certificate')->assertNotFound();
        $this->actingAs($this->agent)->post('/agent/academy/vendor-care/lessons/'.$course->lessons()->value('id').'/complete');
        SimSession::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->agent->id, 'scenario' => 'appraisal', 'difficulty' => 'easy',
            'persona' => ['role' => 'vendor'], 'turns' => [], 'status' => 'finished', 'score' => 64, 'finished_at' => now()]);

        $this->actingAs($this->agent)->get('/agent/academy/vendor-care')->assertInertia(fn (AssertableInertia $page) => $page->where('certificate', true));
        $this->actingAs($this->agent)->get('/agent/academy/vendor-care/certificate')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('academy/certificate')->where('name', 'Sam')->where('course', 'Vendor-care')->where('agency', 'Harbour Realty'));

        $this->actingAs($this->agent)->get('/agency/academy/team')->assertForbidden();
        $this->actingAs($this->principal)->get('/agency/academy')->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', true)->where('ownCourses', false));
        $this->actingAs($this->principal)->get('/agency/academy/team')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('academy/team')->has('members', 2)
            ->where('members.1.name', 'Sam')->where('members.1.lessons', 1)->where('members.1.courses', 1)->where('members.1.practice', 1)->where('members.1.practice_score', 64)
            ->where('members.0.name', 'Pat')->where('members.0.lessons', 0));
    }

    public function test_agency_courses_need_hqs_switch_and_stay_inside_the_agency(): void
    {
        $this->actingAs($this->principal)->get('/agency/academy/manage')->assertForbidden();
        $this->hq()->put("/admin/academy/agencies/{$this->agency->id}", ['own_courses' => true])->assertSessionHasNoErrors();
        $this->hq()->get('/admin/academy')->assertInertia(fn (AssertableInertia $page) => $page->where('ownCourses.0.name', 'Harbour Realty'));

        $this->actingAs($this->principal)->post('/agency/academy/manage/courses', ['title' => 'Our listing script', 'topic' => 'prospecting', 'level' => 'core'])->assertRedirect();
        $course = Course::query()->where('agency_id', $this->agency->id)->sole();
        $this->actingAs($this->principal)->post("/agency/academy/manage/courses/{$course->id}/lessons", ['title' => 'The script', 'body' => 'Say hello.', 'minutes' => 4, 'questions' => []])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->put("/agency/academy/manage/courses/{$course->id}/status", ['status' => 'published'])->assertSessionHasNoErrors();
        $this->lesson(null, 'hq-course');

        $this->actingAs($this->agent)->get('/agent/academy')->assertInertia(fn (AssertableInertia $page) => $page->has('courses', 2)->where('courses.1.from_agency', true));
        $this->actingAs($this->agent)->post('/agency/academy/manage/courses', ['title' => 'Nope', 'topic' => 'selling', 'level' => 'core'])->assertForbidden();

        // Another agency can't see or edit it.
        $other = Agency::factory()->create(['academy_own_courses' => true]);
        $boss = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($boss)->get('/agency/academy/our-listing-script')->assertNotFound();
        $this->actingAs($boss)->get("/agency/academy/manage/courses/{$course->id}")->assertNotFound();
        $lesson = $course->lessons()->sole();
        $this->actingAs($boss)->delete("/agency/academy/manage/lessons/{$lesson->id}")->assertNotFound();

        // HQ switching it off takes the agency's courses back to draft.
        $this->hq()->put("/admin/academy/agencies/{$this->agency->id}", ['own_courses' => false]);
        $this->assertSame('draft', $course->refresh()->status);
        $this->actingAs($this->agent)->get('/agent/academy')->assertInertia(fn (AssertableInertia $page) => $page->has('courses', 1));
    }

    public function test_the_agency_ai_builder_costs_one_credit_and_gives_it_back_on_failure(): void
    {
        $this->agency->forceFill(['academy_own_courses' => true])->save();
        $ai = new FakeAiClient;
        $ai->push('not json');
        $ai->push(json_encode(['title' => 'Our way', 'summary' => 'How we work.', 'lessons' => [
            ['title' => 'Day one', 'minutes' => 5, 'body' => 'Welcome to the team.', 'quiz' => []],
        ]]));
        $this->app->instance(AiClient::class, $ai);
        $brief = ['topic' => 'selling', 'subject' => 'Our listing process', 'audience' => 'new', 'level' => 'starter', 'lessons' => 3];

        $this->actingAs($this->principal)->post('/agency/academy/manage/build', $brief)->assertSessionHasErrors('ai');
        $this->assertSame(300, app(AiCredits::class)->left($this->agency->id));

        $this->actingAs($this->principal)->post('/agency/academy/manage/build', $brief)->assertRedirect();
        $this->assertSame(299, app(AiCredits::class)->left($this->agency->id));
        $course = Course::query()->where('agency_id', $this->agency->id)->sole();
        $this->assertTrue($course->ai_draft);
        $this->assertSame('draft', $course->status);
    }

    public function test_reserved_paths_never_become_course_slugs(): void
    {
        $this->hq()->post('/admin/academy/courses', ['title' => 'Team', 'topic' => 'selling', 'level' => 'core']);
        $this->assertSame('team-course', Course::query()->sole()->slug);
        $this->assertSame(70, Academy::PASS_MARK);
    }
}
