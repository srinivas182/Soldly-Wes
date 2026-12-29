<?php

namespace Tests\Feature\Ai;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\Bot\AskSoldly;
use App\Domain\Ai\Bot\BotEngine;
use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "Ask <brand>" everywhere: HQ gets it too, and the website bot answers more usefully. */
class AskEverywhereTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admins_ask_questions_answered_from_live_numbers(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Agency::factory()->count(3)->create();
        $ai = (new FakeAiClient)->push('You have **3 agencies**.');
        $this->app->instance(AiClient::class, $ai);
        $hq = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($hq)->postJson('/admin/ask', ['question' => 'How many agencies?', 'history' => [['role' => 'you', 'text' => 'Hi'], ['role' => 'ask', 'text' => 'Hello']]])
            ->assertOk()->assertJson(['answer' => 'You have **3 agencies**.']);
        $system = $ai->calls[0]['system'];
        $this->assertStringContainsString('Ask SoldSolo', $system);
        $this->assertStringContainsString('Agencies (all / new this month / new in the last 7 days): 3 / 3 / 3', $system);
        $this->assertStringContainsString('HQ: Hi', $ai->calls[0]['content'][0]['text']);

        $staff = User::factory()->support()->withTwoFactor()->create();
        $this->actingAs($staff)->postJson('/admin/ask', ['question' => 'x'])->assertForbidden();

        $this->app->instance(AiClient::class, new NoAiClient);
        $this->actingAs($hq)->postJson('/admin/ask', ['question' => 'x'])->assertUnprocessable();
    }

    public function test_the_website_bot_ends_with_buttons_not_dangling_lead_ins(): void
    {
        $ai = (new FakeAiClient)->push("Plans start at \$50 a month.\n\nWant to see it in action?\n\nOr start free:\n[[START_TRIAL]]");
        $this->app->instance(AiClient::class, $ai);
        $c = BotConversation::query()->create(['public_id' => (string) Str::ulid(), 'site' => 'main', 'bot_name' => 'Ask SoldSolo', 'messages' => [['role' => 'visitor', 'text' => 'Cost?']]]);
        $reply = app(BotEngine::class)->reply($c, 'Role.', 'FACTS', ['BOOK_DEMO', 'START_TRIAL']);
        $this->assertSame(['START_TRIAL'], $reply['actions']);
        $this->assertSame("Plans start at \$50 a month.\n\nWant to see it in action?", $reply['text']);
        $this->assertStringContainsString('how much they could save', $ai->calls[0]['system']);
        $this->assertStringContainsString('at the very end of your reply', $ai->calls[0]['system']);
    }

    public function test_the_facts_say_private_selling_is_run_by_the_platform_alone(): void
    {
        // Sprint 69.4 (owner, 29 Dec 2026): agencies and solo agents don't sell private-sale packages.
        $facts = app(AskSoldly::class)->facts();
        $this->assertStringContainsString('agencies and solo agents do not sell private-sale packages', $facts);
        $this->assertStringContainsString('Solo Start: $69', $facts);
        $this->assertStringContainsString('Ask SoldSolo request', $facts);
    }
}
