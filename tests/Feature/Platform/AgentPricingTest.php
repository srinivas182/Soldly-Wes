<?php

namespace Tests\Feature\Platform;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Marketing\AgentPricing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 37.2: $50 for the agency plus a price per agent, and what each plan includes. */
class AgentPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_plans_become_an_agency_fee_plus_a_price_per_agent(): void
    {
        $this->assertSame(3, app(AgentPricing::class)->apply());
        $pro = AgencyPlan::query()->where('slug', 'pro')->firstOrFail();
        $this->assertSame([AgencyPlan::PER_AGENCY, 5000, 0, 14900, 149000], [$pro->pricing_model, $pro->monthly_price_cents, $pro->included_agents, $pro->extra_agent_monthly_cents, $pro->extra_agent_yearly_cents]);
        $this->assertSame('Auto-publish to socialrealestate.ai, plus realestate.com.au and Domain', AgencyPlan::query()->where('slug', 'starter')->firstOrFail()->features[0]);

        // An agency with 4 agents on Pro: $50 + 4 × $149 a month.
        $this->assertSame(5000 + 4 * 14900, app(PlanPricing::class)->quote($pro, BillingInterval::Month, 4, false)['subtotal_cents']);
    }

    public function test_starter_switches_off_the_pro_tools_unless_hq_already_chose(): void
    {
        app(AgentPricing::class)->apply();
        $off = (array) app(Settings::class)->get('agent_tools.off_by_plan');
        $this->assertSame(['plans', 'newsletters', 'goals', 'briefs', 'ads'], $off['starter']);
        $this->assertSame([], $off['pro']);

        app(Settings::class)->set('agent_tools.off_by_plan', ['starter' => ['ads']]);
        app(AgentPricing::class)->apply();
        $this->assertSame(['starter' => ['ads']], app(Settings::class)->get('agent_tools.off_by_plan'));
    }

    public function test_pricing_page_shows_what_each_plan_includes_from_the_tool_switches(): void
    {
        app(AgentPricing::class)->apply();
        $this->get('/pricing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/pricing')->has('plans', 3)
            ->where('comparison', fn ($rows) => ($ads = collect($rows)->firstWhere('title', 'Paid ads')) !== null
                && $ads['plans'] === ['starter' => false, 'pro' => true, 'network' => true]
                && collect($rows)->firstWhere('title', 'Ask SoldSolo')['ai'] === true
                && collect($rows)->firstWhere('title', 'Your own website')['plans']['starter'] === true
                && collect($rows)->firstWhere('title', 'AI phone line')['plans'] === ['starter' => false, 'pro' => true, 'network' => true]
                && collect($rows)->firstWhere('title', 'Networks and referrals')['plans'] === ['starter' => false, 'pro' => false, 'network' => true]));

        // The same switch the app enforces: an agent on Starter can't use paid ads.
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $agency->subscription()->create(['agency_plan_id' => AgencyPlan::query()->where('slug', 'starter')->value('id'), 'status' => 'trialing', 'interval' => 'month']);
        $this->assertFalse(app(AgentTools::class)->enabled($agency->id, $agent->id, 'ads'));
    }

    public function test_sell_it_yourself_has_the_private_seller_packages(): void
    {
        $this->get('/pricing/sell-it-yourself')->assertOk()
            ->assertSee('<link rel="canonical" href="http://localhost/pricing/sell-it-yourself">', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('platform/sell-it-yourself')->has('packages')->has('houseUrl'));
    }
}
