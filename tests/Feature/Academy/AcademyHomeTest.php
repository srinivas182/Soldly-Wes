<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Models\LessonProgress;
use App\Domain\Academy\Models\SimSession;
use App\Domain\Academy\StarterCourses;
use App\Domain\Academy\StarterLibrary;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.1: the Australian starter library, safe upgrades, and the Academy home. */
class AcademyHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_the_library_has_seven_australian_courses_of_five_lessons(): void
    {
        $this->artisan('soldly:academy:starter')->expectsOutput('Starter courses added: 7, upgraded: 0.')->assertSuccessful();
        $courses = Course::query()->whereNull('agency_id')->withCount('lessons')->get();
        $this->assertCount(7, $courses);
        $this->assertSame([5], $courses->pluck('lessons_count')->unique()->values()->all());
        $this->assertSame(StarterLibrary::VERSION, $courses->first()->starter_version);
        $vic = Lesson::query()->where('title', "Your state's price rules before you quote")->sole();
        $this->assertStringContainsString('Statement of Information', (string) $vic->body);
        $this->assertGreaterThanOrEqual(5, $vic->questions()->count());
        $this->assertSame([1, 2, 3], $vic->questions()->pluck('level')->unique()->sort()->values()->all());
        foreach (StarterLibrary::courses() as $c) {
            foreach ($c['lessons'] as $l) {
                foreach ($l['quiz'] as $q) {
                    $this->assertArrayHasKey($q['answer'], $q['options'], $q['question']);
                }
            }
        }
    }

    public function test_version_one_courses_upgrade_in_place_and_keep_progress_but_hq_edits_are_never_overwritten(): void
    {
        // A version-1 course as Sprint 41.1 installed it, with an agent's progress on its second lesson.
        $v1 = Course::query()->create(['agency_id' => null, 'title' => 'Winning the listing appointment', 'slug' => 'winning-the-listing-appointment', 'topic' => 'prospecting', 'status' => 'published', 'starter_key' => 'listing-appointment', 'starter_version' => 1]);
        $v1->lessons()->create(['title' => 'Prepare before you arrive', 'minutes' => 6, 'position' => 0]);
        $run = $v1->lessons()->create(['title' => 'Run the appointment as a conversation', 'minutes' => 7, 'position' => 1]);
        $v1->lessons()->create(['title' => 'Follow up that gets a decision', 'minutes' => 5, 'position' => 2]);
        $edited = Course::query()->create(['agency_id' => null, 'title' => 'Our negotiation', 'slug' => 'negotiation-fundamentals', 'topic' => 'negotiation', 'status' => 'published', 'starter_key' => 'negotiation', 'starter_version' => 1, 'hq_edited' => true]);
        $edited->lessons()->create(['title' => 'HQ wrote this', 'minutes' => 3]);
        $agent = User::factory()->create();
        LessonProgress::query()->create(['user_id' => $agent->id, 'lesson_id' => $run->id, 'completed_at' => now()]);

        $this->assertSame(['added' => 0, 'upgraded' => 1], app(StarterCourses::class)->sync());

        $v1->refresh();
        $this->assertSame(StarterLibrary::VERSION, $v1->starter_version);
        $this->assertCount(5, $v1->lessons);
        $this->assertSame('Run the appointment as a conversation', $run->refresh()->title);
        $this->assertSame(2, $run->position); // moved to its new place, same row
        $this->assertSame(1, LessonProgress::query()->where('lesson_id', $run->id)->count());
        $this->assertNotEmpty($v1->outcomes);
        $this->assertSame('HQ wrote this', $edited->lessons()->sole()->title); // never overwritten
        $this->assertSame(0, app(StarterCourses::class)->upgrade()); // idempotent

        // Editing through HQ's editor marks the course as edited.
        $hq = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($hq)->withSession(['auth.password_confirmed_at' => time()])
            ->put("/admin/academy/courses/{$v1->id}", ['title' => 'Winning listings', 'topic' => 'prospecting', 'level' => 'starter'])->assertSessionHasNoErrors();
        $this->assertTrue($v1->refresh()->hq_edited);
    }

    public function test_the_home_shows_continue_weekly_goal_streak_and_the_path(): void
    {
        app(StarterCourses::class)->install();
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create(['name' => 'Sam Nguyen']);

        $this->actingAs($agent)->get('/agent/academy')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('firstName', 'Sam')
            ->where('home.continue.slug', 'winning-the-listing-appointment')->where('home.continue.number', 1)
            ->where('home.weekly_goal', 3)->where('home.streak', 0)->has('home.path', 7)->where('home.path.1.slug', 'working-with-buyers'));

        $course = Course::query()->where('starter_key', 'vendor-care')->sole();
        $first = $course->lessons()->first();
        $this->actingAs($agent)->get("/agent/academy/vendor-care-from-listing-to-settlement/lessons/{$first->id}");
        $served = (array) session("academy_quiz.{$first->id}");
        $answers = $first->questions()->whereIn('id', $served)->pluck('answer', 'id')->all();
        $this->actingAs($agent)->post("/agent/academy/vendor-care-from-listing-to-settlement/lessons/{$first->id}/complete", ['answers' => $answers])
            ->assertSessionHas('academy_result', fn (array $r) => $r['passed'] === true);
        LessonProgress::query()->create(['user_id' => $agent->id, 'lesson_id' => $course->lessons()->skip(1)->value('id'), 'completed_at' => now()->subDay()]);
        SimSession::query()->create(['agency_id' => $agency->id, 'user_id' => $agent->id, 'scenario' => 'appraisal', 'difficulty' => 'easy', 'persona' => [], 'turns' => [], 'status' => 'finished', 'score' => 80, 'finished_at' => now()->subDays(2)]);

        $this->actingAs($agent)->put('/agent/academy/goal', ['weekly_goal' => 5])->assertSessionHasNoErrors();
        $this->actingAs($agent)->put('/agent/academy/goal', ['weekly_goal' => 50])->assertSessionHasErrors('weekly_goal');
        $this->actingAs($agent)->get('/agent/academy')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('home.continue.slug', 'vendor-care-from-listing-to-settlement')->where('home.continue.number', 3)
            ->where('home.weekly_goal', 5)->where('home.streak', 3)->where('home.practice_average', 80));

        $this->actingAs($agent)->get('/agent/academy/vendor-care-from-listing-to-settlement')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('course.outcomes', 4)->where('course.checked_on', '15 December 2026'));
    }
}
