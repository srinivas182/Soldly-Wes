<?php

namespace Tests\Feature\Marketplace;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketplace\AgencyStats;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\MarketplaceStatement;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use MarketplaceFixtures, RefreshDatabase;

    private Suburb $seaview;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->seller = User::factory()->create(['name' => 'Sally Seller']);
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function confirmed(Agency $agency, array $attributes = []): HelpTask
    {
        $agent = AgentProfile::acrossAgencies()->where('agency_id', $agency->id)->first();

        return HelpTask::query()->create([
            'seller_id' => $this->seller->id, 'suburb_id' => $this->seaview->id, 'address' => '1 Beach Rd, Seaview VIC 3999', 'state' => 'VIC',
            'task_type' => 'host_open_home', 'agency_id' => $agency->id, 'agent_profile_id' => $agent?->id, 'price_cents' => 22000, 'status' => 'confirmed',
            'confirmed_at' => now()->subDays(2), 'accepted_at' => now()->subDays(5), ...$attributes,
        ]);
    }

    public function test_only_the_seller_reviews_a_confirmed_job_once_within_30_days_and_the_agency_replies_once(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview);
        $task = $this->confirmed($harbour);
        $old = $this->confirmed($harbour, ['confirmed_at' => now()->subDays(31)]);

        $this->actingAs($this->seller)->get('/get-help/tasks/'.$task->id)->assertInertia(fn (AssertableInertia $p) => $p->where('can_review', true));
        $this->post('/get-help/tasks/'.$task->id.'/review', ['stars' => 5, 'text' => 'Ran a great open home.'])->assertSessionHas('status');
        $this->post('/get-help/tasks/'.$task->id.'/review', ['stars' => 1])->assertSessionHasErrors('stars');
        $this->post('/get-help/tasks/'.$old->id.'/review', ['stars' => 4])->assertSessionHasErrors('stars');
        $this->actingAs(User::factory()->create())->post('/get-help/tasks/'.$task->id.'/review', ['stars' => 1])->assertNotFound();

        $stats = app(AgencyStats::class)->for($harbour->id);
        $this->assertSame(5.0, $stats['rating']);
        $this->assertSame(1, $stats['reviews']);

        $review = AgencyReview::query()->firstOrFail();
        $this->actingAs($principal)->post('/agency/help/reviews/'.$review->id.'/reply', ['reply' => 'Thanks Sally!'])->assertSessionHas('status');
        $this->post('/agency/help/reviews/'.$review->id.'/reply', ['reply' => 'Again'])->assertSessionHasErrors('reply');

        $this->get('http://homes.soldly.test/local-agents/'.$harbour->slug)->assertInertia(fn (AssertableInertia $p) => $p->component('storefront/local-agency')
            ->where('reviews.0.stars', 5)->where('reviews.0.by', 'Sally')->where('reviews.0.reply', 'Thanks Sally!')->where('agency.reviews', 1));
    }

    public function test_soldly_removes_a_reported_review_only_for_a_listed_reason_and_logs_it(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview);
        $task = $this->confirmed($harbour);
        $this->actingAs($this->seller)->post('/get-help/tasks/'.$task->id.'/review', ['stars' => 1, 'text' => 'Call me on 0412 345 678, the agent was awful.']);
        $review = AgencyReview::query()->firstOrFail();

        $this->actingAs($principal)->post('/agency/help/reviews/'.$review->id.'/report', ['reason' => 'It has a phone number in it.'])->assertSessionHas('status');
        $this->assertSame('reported', $review->refresh()->status);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/marketplace')->assertInertia(fn (AssertableInertia $p) => $p->component('admin/marketplace')->has('reviews', 1));
        $this->post('/admin/marketplace/reviews/'.$review->id, ['action' => 'remove', 'reason' => 'too harsh'])->assertSessionHasErrors('reason');
        $this->post('/admin/marketplace/reviews/'.$review->id, ['action' => 'remove', 'reason' => 'personal'])->assertSessionHas('status');
        $this->assertSame('removed', $review->refresh()->status);
        $this->assertSame('personal', $review->removed_reason);
        $this->assertSame(0, app(AgencyStats::class)->for($harbour->id)['reviews']);
        $this->assertTrue(AuditLog::query()->where('event', 'agency_review.removed')->exists());
    }

    public function test_reports_scorecards_rankings_and_monthly_statements(): void
    {
        [$harbour, $principal] = $this->helpAgency($this->seaview);
        $this->helpAgency($this->seaview, ['host_open_home' => 300], 'Bay Agents');
        $this->confirmed($harbour);
        $this->confirmed($harbour, ['assisted' => true, 'price_cents' => 20000, 'confirmed_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(3)]);

        $this->artisan('soldly:help:snapshot')->assertSuccessful();
        $this->artisan('soldly:help:statements')->assertSuccessful();
        $statement = MarketplaceStatement::query()->where('agency_id', $harbour->id)->firstOrFail();
        $this->assertSame(1, $statement->jobs);
        $this->assertSame(3000, $statement->fee_cents);
        $this->assertSame(17000, $statement->payable_cents);

        $this->actingAs($principal)->get('/agency/help/reports')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/help-reports')
            ->where('totals.jobs', 2)->where('totals.earned_cents', 18700 + 17000)->where('ranking.0.suburb', 'Seaview')->has('statements', 1)->has('agents', 1));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/marketplace?month='.now()->subMonthNoOverflow()->format('Y-m'))->assertInertia(fn (AssertableInertia $p) => $p->has('statements', 1)->has('by_state', 1));
        $this->post('/admin/marketplace/statements/'.$statement->id.'/paid')->assertSessionHas('status');
        $this->assertNotNull($statement->refresh()->paid_at);
    }

    public function test_an_agent_sees_their_scorecard(): void
    {
        [$harbour] = $this->helpAgency($this->seaview);
        $agentUser = User::factory()->memberOf($harbour, AgencyRole::Agent)->create();
        $profile = AgentProfile::acrossAgencies()->create(['agency_id' => $harbour->id, 'user_id' => $agentUser->id, 'slug' => 'ash', 'licence_number' => '2033333', 'licence_state' => 'VIC', 'marketplace' => true]);
        $task = $this->confirmed($harbour, ['agent_profile_id' => $profile->id]);
        AgencyReview::query()->create(['help_task_id' => $task->id, 'agency_id' => $harbour->id, 'agent_profile_id' => $profile->id, 'seller_id' => $this->seller->id, 'stars' => 4, 'task_type' => 'host_open_home']);

        $this->actingAs($agentUser)->get('/agent/scorecard')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agent/scorecard')
            ->where('figures.jobs', 1)->where('rating', 4)->where('reviews', 1)->has('tips'));
    }
}
