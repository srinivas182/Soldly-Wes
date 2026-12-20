<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.3: a prospect opens in a panel over the board, with one timeline. */
class DealPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_shows_the_prospect_and_a_timeline_newest_first(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $deal = PipelineDeal::query()->create(['agency_id' => $agency->id, 'agent_id' => $sam->id, 'name' => 'Kim Park', 'address' => '12 Wren Street', 'source' => 'manual', 'stage' => 'new', 'message' => 'Thinking of selling in March']);
        $this->travel(1)->minutes();
        app(Pipeline::class)->activity($deal, $sam, 'call', 'Spoke to Kim, appraisal next week');

        $this->actingAs($sam)->get("http://localhost/agent/pipeline?deal={$deal->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('panel.deal.name', 'Kim Park')
            ->where('panel.timeline.0.kind', 'Call')->where('panel.timeline.0.body', 'Spoke to Kim, appraisal next week')
            ->where('panel.timeline.1.kind', 'Enquiry'));

        // Another agent's prospect never opens for Sam.
        $aisha = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $hers = PipelineDeal::query()->create(['agency_id' => $agency->id, 'agent_id' => $aisha->id, 'name' => 'Not Sams', 'address' => '1 Road', 'source' => 'manual', 'stage' => 'new']);
        $this->actingAs($sam)->get("http://localhost/agent/pipeline?deal={$hers->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('panel', null));
    }

    public function test_the_next_step_can_be_changed_on_its_own(): void
    {
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $deal = PipelineDeal::query()->create(['agency_id' => $agency->id, 'agent_id' => $sam->id, 'name' => 'Kim Park', 'address' => '12 Wren Street', 'source' => 'manual', 'stage' => 'new']);

        $this->actingAs($sam)->put("http://localhost/agent/pipeline/{$deal->id}/next-step", ['next_action' => 'Send comparable sales', 'next_action_at' => '2027-01-05T10:00'])
            ->assertSessionHas('status', 'Next step saved.');
        $deal->refresh();
        $this->assertSame('Send comparable sales', $deal->next_action);
        $this->assertSame('2027-01-04 23:00', $deal->next_action_at?->format('Y-m-d H:i')); // 10am Sydney, stored in UTC
        $this->assertSame('Kim Park', $deal->name, 'Nothing else changes.');
    }
}
