<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\SimSession;
use App\Domain\Academy\SimScenarios;
use App\Domain\Academy\Simulator;
use App\Domain\Academy\StarterCourses;
use App\Domain\Academy\StarterLibrary;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 42.3: three scenarios per course, levels you unlock, varied people, conversations handled. */
class PracticeLevelsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    private function finished(string $scenario, string $level, int $score, string $who = 'a young family'): void
    {
        SimSession::query()->create(['agency_id' => $this->agency->id, 'user_id' => $this->agent->id, 'scenario' => $scenario, 'difficulty' => $level,
            'persona' => ['role' => 'vendor', 'who' => $who], 'turns' => [], 'status' => 'finished', 'score' => $score, 'finished_at' => now()]);
    }

    public function test_every_starter_course_has_three_scenarios(): void
    {
        $byCourse = collect(SimScenarios::ALL)->groupBy('course')->map->count()->all();
        foreach (StarterLibrary::courses() as $c) {
            $this->assertSame(3, $byCourse[$c['key']] ?? 0, $c['key']);
        }
        foreach (SimScenarios::ALL as $s) {
            $this->assertArrayHasKey($s['role'], SimScenarios::PEOPLE);
        }
    }

    public function test_levels_unlock_after_two_strong_sessions_in_a_row(): void
    {
        $sim = app(Simulator::class);
        $this->assertSame(['easy'], $sim->unlocked($this->agent, 'appraisal'));
        $this->actingAs($this->agent)->post('/agent/academy/practice', ['scenario' => 'appraisal', 'difficulty' => 'realistic'])->assertSessionHasErrors('difficulty');

        $this->finished('appraisal', 'easy', 80);
        $this->finished('appraisal', 'easy', 60); // the last two must both be 75+
        $this->assertSame(['easy'], $sim->unlocked($this->agent, 'appraisal'));
        $this->finished('appraisal', 'easy', 76);
        $this->finished('appraisal', 'easy', 90);
        $this->assertSame(['easy', 'realistic'], $sim->unlocked($this->agent, 'appraisal'));
        $this->assertSame(['easy'], $sim->unlocked($this->agent, 'commission')); // per scenario

        $this->finished('appraisal', 'realistic', 75);
        $this->finished('appraisal', 'realistic', 88);
        $this->assertSame(['easy', 'realistic', 'tough'], $sim->unlocked($this->agent, 'appraisal'));
    }

    public function test_the_practice_page_groups_by_course_and_counts_conversations(): void
    {
        app(StarterCourses::class)->install();
        $this->finished('commission', 'easy', 81);
        $this->finished('commission', 'easy', 64);
        $this->actingAs($this->agent)->get('/agent/academy/practice?course=negotiation')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('scenarios', 21)->where('focus', 'negotiation')->where('handled', 2)->where('courses.negotiation', 'Negotiation fundamentals')
            ->where('scenarios.1.key', 'commission')->where('scenarios.1.best', 81)->where('scenarios.1.unlocked', ['easy']));
    }

    public function test_each_session_is_a_different_kind_of_person_from_last_time(): void
    {
        $ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $ai);
        $last = null;
        for ($i = 0; $i < 6; $i++) {
            $ai->push('Hello there.');
            $this->actingAs($this->agent)->post('/agent/academy/practice', ['scenario' => 'investor_buyer', 'difficulty' => 'easy'])->assertRedirect();
            $session = SimSession::query()->latest('id')->first();
            $this->assertContains($session->persona['who'], SimScenarios::PEOPLE['buyer']);
            $this->assertNotSame($last, $session->persona['who']);
            $this->assertContains($session->persona['name'], SimScenarios::NAMES);
            $this->assertStringContainsString('Your first name is '.$session->persona['name'], end($ai->calls)['system']);
            $last = $session->persona['who'];
        }
    }
}
