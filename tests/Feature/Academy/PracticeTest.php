<?php

namespace Tests\Feature\Academy;

use App\Domain\Academy\Models\SimSession;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 41.3: the AI simulator, 1 AI credit per session, scored with feedback. */
class PracticeTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $agent;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->agency = Agency::factory()->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
    }

    public function test_a_practice_session_runs_and_is_scored_for_one_credit(): void
    {
        Listing::factory()->create(['agency_id' => $this->agency->id, 'suburb_name' => 'Busselton', 'state' => 'WA', 'bedrooms' => 4, 'price_min' => 850000, 'price_max' => 900000, 'status' => ListingStatus::Active]);
        $this->actingAs($this->agent)->get('/agent/academy/practice')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('academy/practice')->where('available', true)->has('scenarios', 21)->where('credits', 300));

        $this->ai->push('Vendor: Hi, come in. I\'m Sue. Call me on 0412 345 678.');
        $this->actingAs($this->agent)->post('/agent/academy/practice', ['scenario' => 'appraisal', 'difficulty' => 'easy'])->assertRedirect();
        $session = SimSession::query()->sole();
        $this->assertSame('vendor', $session->persona['role']);
        $this->assertSame('Busselton', $session->persona['example']['suburb']);
        $this->assertArrayNotHasKey('address', $session->persona['example']);
        $this->assertSame('Hi, come in. I\'m Sue. Call me on .', $session->turns[0]['text']); // no contact details
        $this->assertStringContainsString('$850,000 to $900,000', $this->ai->calls[0]['system']);
        $this->assertStringContainsString('friendly and open', $this->ai->calls[0]['system']);
        $this->assertSame(299, app(AiCredits::class)->left($this->agency->id));

        $this->ai->push('Why should I choose you?');
        $this->actingAs($this->agent)->post("/agent/academy/practice/{$session->id}/reply", ['text' => 'Thanks Sue. What made you think about selling?']);
        $this->assertCount(3, $session->refresh()->turns);
        $this->assertStringContainsString('Agent: Thanks Sue', $this->ai->calls[1]['content'][0]['text']);

        $this->ai->push(json_encode(['scores' => ['rapport' => 15, 'discovery' => 18, 'value' => 12, 'objections' => 99, 'closing' => 5], 'went_well' => ['Good opening question'], 'do_better' => ['Show evidence', 'Agree a next step', 'Ask about timing'], 'try_saying' => 'Can I come back Thursday with the sales evidence?']));
        $this->actingAs($this->agent)->post("/agent/academy/practice/{$session->id}/finish");
        $session->refresh();
        $this->assertSame('finished', $session->status);
        $this->assertSame(70, $session->score); // 15+18+12+20 (capped)+5
        $this->assertCount(3, $session->feedback['do_better'] ?? []);
        $this->actingAs($this->agent)->get("/agent/academy/practice/{$session->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('academy/practice-session')->where('session.score', 70)->where('session.status', 'finished'));

        // Finished sessions take no more replies; one credit was used in total.
        $this->actingAs($this->agent)->post("/agent/academy/practice/{$session->id}/reply", ['text' => 'Hello?'])->assertSessionHasErrors('text');
        $this->assertSame(1, (int) DB::table('agency_ai_credits')->where('source', 'academy_simulator')->sum('credits'));
    }

    public function test_no_credits_or_a_failed_ai_costs_nothing(): void
    {
        $this->ai->push('');
        $this->actingAs($this->agent)->post('/agent/academy/practice', ['scenario' => 'buyer_offer', 'difficulty' => 'easy'])->assertSessionHasErrors('practice');
        $this->assertSame(300, app(AiCredits::class)->left($this->agency->id)); // given back

        app(Settings::class)->set('ai_credits.included', ['starter' => 0, 'pro' => 0, 'network' => 0]);
        $this->actingAs($this->agent)->post('/agent/academy/practice', ['scenario' => 'buyer_offer', 'difficulty' => 'easy'])->assertSessionHasErrors('practice');
        $this->assertSame(0, SimSession::query()->where('status', 'active')->count());
    }

    public function test_people_only_see_their_own_sessions_and_the_turn_limit_ends_it(): void
    {
        $this->ai->push('Hello.');
        $this->actingAs($this->agent)->post('/agent/academy/practice', ['scenario' => 'interview', 'difficulty' => 'easy']);
        $session = SimSession::query()->sole();
        $colleague = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($colleague)->get("/agent/academy/practice/{$session->id}")->assertNotFound();

        for ($i = 0; $i < 12; $i++) {
            $this->ai->push('Tell me more.');
        }
        $this->ai->push(json_encode(['scores' => ['rapport' => 10, 'discovery' => 10, 'value' => 10, 'objections' => 10, 'closing' => 10], 'do_better' => ['Be specific']]));
        for ($i = 0; $i < 12; $i++) {
            $this->actingAs($this->agent)->post("/agent/academy/practice/{$session->id}/reply", ['text' => "Answer {$i}"]);
        }
        $this->assertSame('finished', $session->refresh()->status);
        $this->assertSame(50, $session->score);

        // "practice" never clashes with a course slug.
        $this->actingAs($this->agent)->get('/agent/academy/practice')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('academy/practice')->has('recent', 1));
    }
}
