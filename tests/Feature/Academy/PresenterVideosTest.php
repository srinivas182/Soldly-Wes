<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\Course;
use App\Domain\Academy\Models\CourseScenario;
use App\Domain\Academy\Models\Lesson;
use App\Domain\Academy\Simulator;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.4: HeyGen presenter, scripts, videos stored with us, and the one-click builder. */
class PresenterVideosTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'academy.heygen.key' => 'hg-test-key', 'academy.heygen.base' => 'https://api.heygen.test', 'listing.store' => 'local']);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->hq = User::factory()->superAdmin()->withTwoFactor()->create();
        Http::fake([
            'api.heygen.test/v2/avatars' => Http::response(['data' => ['avatars' => [['avatar_id' => 'av1', 'avatar_name' => 'Annie', 'gender' => 'female', 'preview_image_url' => 'https://img.test/annie.png']]]]),
            'api.heygen.test/v2/voices' => Http::response(['data' => ['voices' => [
                ['voice_id' => 'v-us', 'name' => 'Ava', 'language' => 'English', 'gender' => 'female'],
                ['voice_id' => 'v-au', 'name' => 'Olivia - Australian', 'language' => 'English (Australia)', 'gender' => 'female', 'preview_audio' => 'https://audio.test/o.mp3'],
                ['voice_id' => 'v-fr', 'name' => 'Claire', 'language' => 'French'],
            ]]]),
            'api.heygen.test/v2/video/generate' => Http::response(['data' => ['video_id' => 'hgv-1']]),
            'api.heygen.test/v1/video_status.get*' => Http::sequence()
                ->push(['data' => ['status' => 'processing']])
                ->push(['data' => ['status' => 'completed', 'video_url' => 'https://files.heygen.test/v.mp4', 'thumbnail_url' => 'https://files.heygen.test/t.jpg', 'duration' => 61.4]]),
            'files.heygen.test/v.mp4' => Http::response('MP4DATA'),
            'files.heygen.test/t.jpg' => Http::response('JPGDATA'),
        ]);
    }

    private function as(): self
    {
        return $this->actingAs($this->hq)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_hq_picks_a_presenter_with_australian_voices_first(): void
    {
        $this->as()->get('/admin/academy/presenter')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/academy-presenter')->where('connected', true)->where('avatars.0.name', 'Annie')
            ->has('voices', 2)->where('voices.0.id', 'v-au')->where('voices.0.australian', true));
        $this->as()->put('/admin/academy/presenter', ['avatar_id' => 'av1', 'voice_id' => 'v-au', 'avatar_name' => 'Annie', 'voice_name' => 'Olivia'])->assertSessionHasNoErrors();
        $this->assertSame('av1', app(Settings::class)->get('academy.presenter')['avatar_id']);
        $this->as()->post('/admin/integrations/heygen/test')->assertSessionHas('status', fn (string $s) => str_contains($s, '1 presenters available'));
    }

    public function test_a_script_becomes_a_video_stored_with_us_and_played_in_our_player(): void
    {
        app(Settings::class)->set('academy.presenter', ['avatar_id' => 'av1', 'voice_id' => 'v-au', 'avatar_name' => 'Annie', 'voice_name' => 'Olivia']);
        $this->app->instance(AiClient::class, (new FakeAiClient)->push("Welcome. Today we look at the appraisal.\n\nCall me on 0412 345 678."));
        $course = Course::query()->create(['agency_id' => null, 'title' => 'C', 'slug' => 'c', 'topic' => 'selling', 'status' => 'published']);
        $lesson = $course->lessons()->create(['title' => 'Appraisals', 'body' => 'Prepare well.', 'minutes' => 3]);

        $script = $this->as()->postJson("/admin/academy/lessons/{$lesson->id}/script")->assertOk()->json('script');
        $this->assertStringNotContainsString('0412', $script);
        $this->as()->put("/admin/academy/lessons/{$lesson->id}", ['title' => 'Appraisals', 'body' => 'Prepare well.', 'minutes' => 3, 'script' => $script, 'questions' => []])->assertSessionHasNoErrors();
        $this->as()->get("/admin/academy/courses/{$course->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('videos.ready', true)->where('videos.estimate.lessons', 1)->where('lessons.0.script', $script));

        $this->as()->post("/admin/academy/lessons/{$lesson->id}/video")->assertSessionHasNoErrors(); // queued, and the (sync) job starts it
        $lesson->refresh();
        $this->assertSame(['rendering', 'hgv-1'], [$lesson->video_status, $lesson->video_job]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v2/video/generate') && $r['video_inputs'][0]['voice']['voice_id'] === 'v-au' && $r['video_inputs'][0]['character']['avatar_id'] === 'av1' && $r->hasHeader('X-Api-Key', 'hg-test-key'));

        $this->artisan('soldly:academy:videos')->expectsOutput('Videos finished: 0')->assertSuccessful(); // still processing
        $this->artisan('soldly:academy:videos')->expectsOutput('Videos finished: 1')->assertSuccessful();
        $lesson->refresh();
        $this->assertSame(['ready', 'hosted', 61], [$lesson->video_status, $lesson->video_provider, $lesson->video_seconds]);
        Storage::disk('local')->assertExists('academy/'.$lesson->video_path);
        $this->assertSame('MP4DATA', Storage::disk('local')->get('academy/'.$lesson->video_path));

        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get("/agent/academy/c/lessons/{$lesson->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lesson.player.kind', 'file')->where('lesson.player.src', route('academy.media', ['path' => $lesson->video_path])));
        $this->actingAs($agent)->get(route('academy.media', ['path' => $lesson->video_path]))->assertOk();
        $this->actingAs($agent)->get(route('academy.media', ['path' => 'videos/../../.env']))->assertNotFound();

        // Saving the lesson without a video link keeps the presenter video.
        $this->as()->put("/admin/academy/lessons/{$lesson->id}", ['title' => 'Appraisals', 'body' => 'x', 'minutes' => 3, 'questions' => []]);
        $this->assertSame('hosted', $lesson->refresh()->video_provider);
    }

    public function test_videos_need_heygen_a_presenter_and_a_script(): void
    {
        $course = Course::query()->create(['agency_id' => null, 'title' => 'C', 'slug' => 'c', 'topic' => 'selling', 'status' => 'draft']);
        $lesson = $course->lessons()->create(['title' => 'L', 'minutes' => 3]);
        $this->as()->post("/admin/academy/lessons/{$lesson->id}/video")->assertSessionHasErrors('video'); // no presenter
        app(Settings::class)->set('academy.presenter', ['avatar_id' => 'av1', 'voice_id' => 'v-au']);
        $this->as()->post("/admin/academy/lessons/{$lesson->id}/video")->assertSessionHasErrors('video'); // no script
        $this->assertNull($lesson->refresh()->video_status);
    }

    public function test_one_click_builds_scripts_questions_and_scenarios_and_agents_can_practise_them(): void
    {
        $ai = new FakeAiClient;
        $ai->push(json_encode(['title' => 'Off-market sales', 'summary' => 'Sell quietly.', 'lessons' => [
            ['title' => 'When off-market works', 'minutes' => 4, 'body' => 'Some vendors want privacy.', 'quiz' => []],
        ]]));
        $ai->push('Off-market can suit vendors who value privacy.'); // the script
        $ai->push(json_encode(['questions' => [
            ['level' => 1, 'question' => 'Who might prefer off-market?', 'options' => ['Vendors wanting privacy', 'Nobody'], 'answer' => 0],
            ['level' => 3, 'question' => 'A vendor wants off-market but the best price. You…', 'options' => ['Explain the trade-off honestly', 'Promise both'], 'answer' => 0],
        ]]));
        $ai->push(json_encode(['scenarios' => [
            ['label' => 'Private seller', 'role' => 'vendor', 'blurb' => 'Win a quiet listing.', 'brief' => 'You want to sell without a sign.'],
            ['label' => 'Bad role', 'role' => 'alien', 'blurb' => 'x', 'brief' => 'y'],
        ]]));
        $this->app->instance(AiClient::class, $ai);

        $this->as()->post('/admin/academy/build', ['topic' => 'selling', 'subject' => 'Selling off-market', 'audience' => 'experienced', 'level' => 'advanced', 'lessons' => 3])->assertSessionHasNoErrors();
        $course = Course::query()->where('title', 'Off-market sales')->sole();
        $lesson = $course->lessons()->sole();
        $this->assertSame('Off-market can suit vendors who value privacy.', $lesson->script);
        $this->assertSame(2, $lesson->liveQuestions()->count()); // live inside the draft course
        $this->assertSame(['Private seller'], $course->scenarios()->pluck('label')->all());
        $scenario = CourseScenario::query()->sole();
        $this->assertNull(Simulator::scenario($scenario->key(), null)); // draft: nobody can practise it yet

        $course->forceFill(['status' => 'published'])->save();
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agent/academy/practice?course=course-'.$course->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('scenarios', 22)->where('focus', 'course-'.$course->id)->where('courses.course-'.$course->id, 'Off-market sales'));
        $ai->push('Hello, I want this kept quiet.');
        $this->actingAs($agent)->post('/agent/academy/practice', ['scenario' => $scenario->key(), 'difficulty' => 'easy'])->assertRedirect();
        $this->assertStringContainsString('You want to sell without a sign.', end($ai->calls)['system']);
    }
}
