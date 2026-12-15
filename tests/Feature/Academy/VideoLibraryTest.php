<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\StarterCourses;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.5: prepare scripts for the starter library, sign off each course, then make its videos. */
class VideoLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function as(): self
    {
        return $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_scripts_are_written_for_every_starter_lesson_and_kept_if_hq_wrote_one(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        app(StarterCourses::class)->install();
        $course = Course::query()->where('starter_key', 'negotiation')->sole();
        $mine = $course->lessons()->first();
        $mine->forceFill(['script' => 'HQ wrote this.'])->save();
        $ai = new FakeAiClient;
        for ($i = 0; $i < 40; $i++) {
            $ai->push("Script {$i}.");
        }
        $this->app->instance(AiClient::class, $ai);

        $this->as()->post('/admin/academy/library/scripts')->assertSessionHasNoErrors(); // the job runs (sync)
        $this->assertSame(34, count($ai->calls));
        $this->assertSame('HQ wrote this.', $mine->refresh()->script);
        $this->as()->get('/admin/academy/library')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/academy-library')->has('courses', 7)->where('courses.0.scripts', 5)->where('courses.0.reviewed_at', null));
    }

    public function test_starter_videos_wait_for_sign_off_and_edits_clear_it(): void
    {
        config(['academy.heygen.key' => 'k', 'academy.heygen.base' => 'https://api.heygen.test']);
        Http::fake(['api.heygen.test/*' => Http::response(['data' => ['video_id' => 'v1']])]);
        app(Settings::class)->set('academy.presenter', ['avatar_id' => 'a', 'voice_id' => 'v']);
        app(StarterCourses::class)->install();
        $course = Course::query()->where('starter_key', 'market')->sole();
        $course->lessons()->update(['script' => 'Hello agents.']);

        $this->as()->post("/admin/academy/courses/{$course->id}/videos")->assertSessionHasErrors('video');
        $this->as()->post('/admin/academy/lessons/'.$course->lessons()->value('id').'/video')->assertSessionHasErrors('video');

        $this->as()->put("/admin/academy/courses/{$course->id}/sign-off", ['reviewed_by' => 'Jane Trainer'])->assertSessionHasNoErrors();
        $this->assertSame('Jane Trainer', $course->refresh()->reviewed_by);
        $this->as()->post("/admin/academy/courses/{$course->id}/videos")->assertSessionHasNoErrors();
        $this->assertSame(5, $course->lessons()->where('video_status', 'rendering')->count());

        // Changing the content means it has to be checked again.
        $lesson = $course->lessons()->first();
        $this->as()->put("/admin/academy/lessons/{$lesson->id}", ['title' => $lesson->title, 'body' => 'Changed.', 'minutes' => 5, 'questions' => []]);
        $this->assertNull($course->refresh()->reviewed_at);
    }
}
