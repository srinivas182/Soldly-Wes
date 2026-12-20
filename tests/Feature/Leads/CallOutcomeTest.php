<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineActivity;
use App\Domain\Leads\Models\PipelineDeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 50.8: one tap after a call logs it and sets what happens next. */
class CallOutcomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_outcome_logs_the_call_and_sets_the_next_step(): void
    {
        $agency = Agency::factory()->create();
        $sam = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $deal = PipelineDeal::query()->create(['agency_id' => $agency->id, 'agent_id' => $sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'manual', 'stage' => 'new']);
        $this->travelTo(now('Australia/Sydney')->setTime(15, 0));

        $this->actingAs($sam)->post("http://localhost/agent/pipeline/{$deal->id}/call-outcome", ['outcome' => 'no_answer'])->assertSessionHas('status', 'Call logged.');
        $deal->refresh();
        $this->assertSame('Try calling again', $deal->next_action);
        $this->assertSame(now('Australia/Sydney')->addDay()->setTime(10, 0)->format('Y-m-d H:i'), $deal->next_action_at?->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));
        $this->assertNotNull($deal->first_contacted_at, 'Calling stops the reply clock.');

        $this->actingAs($sam)->post("http://localhost/agent/pipeline/{$deal->id}/call-outcome", ['outcome' => 'booked']);
        $this->assertSame('appraisal_booked', $deal->fresh()?->stage);
        $this->assertSame(['No answer.', 'Booked an appraisal.'], PipelineActivity::query()->where('kind', 'call')->orderBy('id')->pluck('body')->all());

        $this->actingAs($sam)->post("http://localhost/agent/pipeline/{$deal->id}/call-outcome", ['outcome' => 'shouted'])->assertSessionHasErrors('outcome');
    }
}
