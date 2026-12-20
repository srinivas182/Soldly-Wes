<?php

namespace Tests\Feature\Copilot;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Models\Task;
use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Contact\Models\Contact;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Sprint 50.10: Ask Soldly makes prospects and moves cards, always after a confirm, within the person's role. */
class CrmActionsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    private FakeAiClient $ai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = Agency::factory()->create(['status' => AgencyStatus::Active]);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Reid']);
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
    }

    private function deal(string $name, ?User $agent = null, array $extra = []): PipelineDeal
    {
        return PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => ($agent ?? $this->sam)->id, 'name' => $name, 'address' => '12 Wren St', 'source' => 'manual', 'stage' => 'new', ...$extra]);
    }

    /** @param  array<string, mixed>  $intent */
    private function ask(User $user, string $area, string $question, array $intent): TestResponse
    {
        $this->ai->push((string) json_encode($intent + ['action' => 'none', 'who' => null, 'address' => null, 'stage' => null, 'reason' => null, 'task' => null, 'due' => null, 'note' => null]));

        return $this->actingAs($user)->postJson("http://localhost/{$area}/copilot/ask", ['question' => $question]);
    }

    public function test_moving_a_card_waits_for_the_confirm_and_is_marked_via_ask_soldly(): void
    {
        $kim = $this->deal('Kim and Lee Park');
        $r = $this->ask($this->sam, 'agent', 'Move Kim and Lee to Appraised', ['action' => 'move', 'who' => 'Kim and Lee', 'stage' => 'appraised'])
            ->assertOk()->assertJsonPath('action.summary', 'Move Kim and Lee Park, 12 Wren St to Appraised.');
        $this->assertSame('new', $kim->fresh()?->stage, 'Nothing changes before the confirm.');

        $id = $r->json('request.id');
        $this->actingAs($this->sam)->postJson("http://localhost/agent/copilot/requests/{$id}/confirm")->assertOk()->assertJsonPath('done', 'Kim and Lee Park is now in Appraised.');
        $this->assertSame('appraised', $kim->fresh()?->stage);
        $this->assertTrue(PipelineActivity::query()->where('body', 'like', '%(via Ask '.Brand::name().')')->exists());
        $this->actingAs($this->sam)->postJson("http://localhost/agent/copilot/requests/{$id}/confirm")->assertStatus(422); // only once
    }

    public function test_a_contact_becomes_a_seller_prospect_and_lost_takes_the_reason(): void
    {
        Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Alex Buyer', 'email' => 'alex@buyer.test', 'kind' => 'buyer', 'source' => 'storefront']);
        $id = $this->ask($this->sam, 'agent', 'Make Alex Buyer a seller prospect for 12 Smith Street', ['action' => 'make_prospect', 'who' => 'Alex Buyer', 'address' => '12 Smith Street'])
            ->assertJsonPath('action.summary', 'Make Alex Buyer (alex@buyer.test) a seller prospect for 12 Smith Street, in New lead.')->json('request.id');
        $this->actingAs($this->sam)->postJson("http://localhost/agent/copilot/requests/{$id}/confirm")->assertOk();
        $deal = PipelineDeal::query()->sole();
        $this->assertSame(['Alex Buyer', '12 Smith Street', 'new', $this->sam->id], [$deal->name, $deal->address, $deal->stage, $deal->agent_id]);

        $id = $this->ask($this->sam, 'agent', 'Mark Alex Buyer lost, went with another agent', ['action' => 'mark_lost', 'who' => 'Alex Buyer', 'reason' => 'went with another agent'])->json('request.id');
        $this->actingAs($this->sam)->postJson("http://localhost/agent/copilot/requests/{$id}/confirm")->assertOk();
        $this->assertSame('lost', $deal->fresh()?->stage);
        $this->assertStringContainsString('went with another agent', (string) $deal->fresh()?->lost_reason);
    }

    public function test_agents_act_only_on_their_own_and_assistants_only_add_notes_and_tasks(): void
    {
        $aisha = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->deal('Sophie Turner', $aisha);
        $this->ask($this->sam, 'agent', 'Move Sophie Turner to Appraised', ['action' => 'move', 'who' => 'Sophie Turner', 'stage' => 'appraised'])
            ->assertStatus(422)->assertJsonValidationErrors('question');

        $tom = User::factory()->memberOf($this->agency, AgencyRole::Assistant)->create();
        $this->ask($tom, 'agency', 'Move Sophie Turner to Appraised', ['action' => 'move', 'who' => 'Sophie Turner', 'stage' => 'appraised'])->assertStatus(422);
        $id = $this->ask($tom, 'agency', 'Add a task to call Sophie Turner on Friday', ['action' => 'add_task', 'who' => 'Sophie Turner', 'task' => 'Call Sophie', 'due' => '2027-01-08'])
            ->assertOk()->json('request.id');
        $this->actingAs($tom)->postJson("http://localhost/agency/copilot/requests/{$id}/confirm")->assertOk()->assertJsonPath('done', 'Task added.');
        $this->assertSame(['Call Sophie'], Task::query()->pluck('title')->all());
    }

    public function test_two_matches_ask_which_one_and_overdue_lists_without_changing_anything(): void
    {
        $a = $this->deal('Jack Taylor');
        $this->deal('Jack Taylor', null, ['address' => '3 Bay Road']);
        $id = $this->ask($this->sam, 'agent', 'Move Jack Taylor to Appraised', ['action' => 'move', 'who' => 'Jack Taylor', 'stage' => 'appraised'])->assertJsonCount(2, 'action.choices')->json('request.id');
        $this->actingAs($this->sam)->postJson("http://localhost/agent/copilot/requests/{$id}/confirm")->assertJsonValidationErrors('choice');
        $this->actingAs($this->sam)->postJson("http://localhost/agent/copilot/requests/{$id}/confirm", ['choice' => $a->id])->assertOk();
        $this->assertSame('appraised', $a->fresh()?->stage);

        $this->deal('Late Lee', null, ['next_action' => 'Call', 'next_action_at' => now()->subDay()]);
        $this->ask($this->sam, 'agent', 'Who’s overdue today?', ['action' => 'overdue'])->assertJsonPath('action.done', true)->assertJsonPath('action.results.0.label', 'Late Lee');
    }
}
