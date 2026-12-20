<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.6: the next step is set for you from the stage, in the agency's own words and timing. */
class NextStepsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $jess;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->agency = Agency::factory()->create();
        $this->jess = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    private function deal(array $extra = []): PipelineDeal
    {
        return PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'manual', 'stage' => 'new', ...$extra]);
    }

    public function test_the_agencys_own_step_and_timing_apply_when_a_prospect_moves(): void
    {
        $this->actingAs($this->sam)->put('http://localhost/agency/pipeline/next-steps', ['steps' => []])->assertForbidden();
        $this->actingAs($this->jess)->put('http://localhost/agency/pipeline/next-steps', ['steps' => ['appraised' => ['text' => 'Send the proposal video', 'days' => 1]]])
            ->assertSessionHas('status');

        $this->travelTo(now('Australia/Sydney')->setTime(15, 0));
        $deal = $this->deal();
        app(Pipeline::class)->move($deal, 'appraised', $this->sam);
        $deal->refresh();
        $this->assertSame('Send the proposal video', $deal->next_action);
        $this->assertSame(now('Australia/Sydney')->addDay()->setTime(9, 0)->utc()->format('Y-m-d H:i'), $deal->next_action_at?->format('Y-m-d H:i'));

        // Stages the agency didn't change keep Soldly's wording.
        app(Pipeline::class)->move($deal, 'proposal_sent', $this->sam);
        $this->assertSame('Follow up the proposal', $deal->fresh()?->next_action);
    }

    public function test_an_agents_own_step_is_kept_and_the_panel_suggests_the_default(): void
    {
        $deal = $this->deal(['next_action' => 'Meet Kim at the cafe']);
        app(Pipeline::class)->move($deal, 'appraised', $this->sam);
        $this->assertSame('Meet Kim at the cafe', $deal->fresh()?->next_action);

        $this->actingAs($this->sam)->get("http://localhost/agent/pipeline?deal={$deal->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('panel.suggested.text', 'Create and send the proposal'));
    }

    public function test_due_and_overdue_steps_are_in_who_to_call(): void
    {
        $kim = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'name' => 'Kim Park', 'mobile' => '0412 555 222', 'kind' => 'vendor', 'source' => 'manual', 'agent_id' => $this->sam->id]);
        $this->deal(['contact_id' => $kim->id, 'next_action' => 'Follow up the proposal'])->forceFill(['next_action_at' => now()->subDay()])->save();

        $people = app(CallList::class)->for($this->sam, $this->agency);
        $kimRow = collect($people)->first(fn ($p) => $p['contact']['id'] === $kim->id);
        $this->assertNotNull($kimRow);
        $this->assertStringContainsString('Overdue: Follow up the proposal', json_encode($kimRow, JSON_UNESCAPED_UNICODE) ?: '');
    }
}
