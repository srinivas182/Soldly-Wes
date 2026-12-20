<?php

namespace Tests\Feature\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Models\PipelineView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 50.9: built-in and saved views of the pipeline board. */
class PipelineViewsTest extends TestCase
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

    private function deal(string $name, string $stage, array $extra = []): PipelineDeal
    {
        $d = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => $name, 'address' => '1 Road', 'source' => 'manual', 'stage' => $stage]);
        $d->forceFill($extra)->save();

        return $d;
    }

    public function test_the_built_in_views_filter_the_board(): void
    {
        $this->deal('Old new lead', 'new', ['created_at' => now()->subDays(20)]);
        $this->deal('Fresh lead', 'new');
        $this->deal('Proposal', 'proposal_sent', ['created_at' => now()->subDays(20)]);
        $this->deal('Late', 'appraised', ['created_at' => now()->subDays(20), 'next_action' => 'Send it', 'next_action_at' => now()->subDay()]);

        $names = fn (string $preset) => $this->actingAs($this->sam)->get("http://localhost/agent/pipeline?preset={$preset}")->viewData('page')['props']['deals'];
        $this->assertSame(['Proposal'], collect($names('proposals'))->pluck('name')->all());
        $this->assertSame(['Late'], collect($names('overdue'))->pluck('name')->all());
        $this->assertSame(['Fresh lead'], collect($names('new_week'))->pluck('name')->sort()->values()->all());
        $this->assertEqualsCanonicalizing(['Proposal', 'Late'], collect($names('hot'))->pluck('name')->all());
    }

    public function test_views_are_saved_for_yourself_or_by_principals_for_the_agency(): void
    {
        $this->actingAs($this->sam)->post('http://localhost/agent/pipeline/views', ['name' => 'My hot ones', 'filters' => ['preset' => 'hot', 'view' => 'board'], 'agency' => true])->assertSessionHas('status', 'View saved.');
        $this->actingAs($this->jess)->post('http://localhost/agency/pipeline/views', ['name' => 'Team overdue', 'filters' => ['preset' => 'overdue'], 'agency' => true])->assertSessionHas('status', 'View saved for the whole agency.');

        $this->actingAs($this->sam)->get('http://localhost/agent/pipeline')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('views', 2)->where('views.0.name', 'Team overdue')->where('views.0.agency', true)->where('views.1.filters.preset', 'hot'));
        $this->actingAs($this->jess)->get('http://localhost/agency/pipeline')->assertInertia(fn (AssertableInertia $page) => $page->has('views', 1)); // Sam's own isn't shared

        $team = PipelineView::query()->whereNull('user_id')->sole();
        $this->actingAs($this->sam)->delete("http://localhost/agent/pipeline/views/{$team->id}")->assertForbidden();
        $this->actingAs($this->jess)->delete("http://localhost/agency/pipeline/views/{$team->id}")->assertSessionHas('status', 'View removed.');
    }
}
