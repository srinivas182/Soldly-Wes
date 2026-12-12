<?php

namespace Tests\Feature\Agent;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Sprint 25.1: the open points from the agent manual.
 */
class AgentFollowupsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Australia/Brisbane'));
        Notification::fake();
        $this->agency = Agency::factory()->create(['status' => AgencyStatus::Active, 'licence_state' => 'QLD']);
        User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_next_step_moves_on_with_the_stage_unless_the_agent_wrote_their_own(): void
    {
        $deal = PipelineDeal::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->sam->id, 'name' => 'Kim Park', 'address' => '12 Wren St', 'source' => 'manual',
            'stage' => 'new', 'next_action' => 'Call to book an appraisal']);
        app(Pipeline::class)->bookAppraisal($deal, $this->sam, now()->addDay(), '12 Wren St');
        $this->assertSame('Prepare comparable sales for the appraisal', $deal->refresh()->next_action);

        $deal->forceFill(['next_action' => 'Ask about the pool fence certificate'])->save();
        app(Pipeline::class)->move($deal, 'appraised', $this->sam);
        $this->assertSame('Ask about the pool fence certificate', $deal->refresh()->next_action);
    }

    public function test_todays_inspections_include_ones_the_agent_hosts_on_other_listings(): void
    {
        $sellers = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'state' => 'QLD', 'status' => ListingStatus::Active]);
        $sellers->inspections()->create(['type' => InspectionType::OpenHome, 'starts_at' => now()->addHours(3), 'ends_at' => now()->addHours(3)->addMinutes(30), 'host_user_id' => $this->sam->id]);

        config(['inertia.ssr.enabled' => false]);
        $this->actingAs($this->sam)->get('/agent')->assertInertia(fn ($p) => $p->has('today', 1)->has('today.0.inspections', 1));
    }
}
