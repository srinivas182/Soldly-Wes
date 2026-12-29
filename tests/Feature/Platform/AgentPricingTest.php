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
use App\Support\Brand;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\DatabaseSeeder;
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
        $this->assertSame([AgencyPlan::PER_AGENCY, 10000, 0, 14900, 149000], [$pro->pricing_model, $pro->monthly_price_cents, $pro->included_agents, $pro->extra_agent_monthly_cents, $pro->extra_agent_yearly_cents]);
        $this->assertSame('Your own sales packages for every type of seller', AgencyPlan::query()->where('slug', 'starter')->firstOrFail()->features[0]);
        $this->assertContains('Agency and agent websites on a '.Brand::name().' web address', AgencyPlan::query()->where('slug', 'starter')->firstOrFail()->features);

        // An agency with 4 agents on Pro: $100 + 4 × $149 a month (agency fee $100 from Sprint 53.5).
        $this->assertSame(10000 + 4 * 14900, app(PlanPricing::class)->quote($pro, BillingInterval::Month, 4, false)['subtotal_cents']);
    }

    /** Sprint 53.5: the 22 Dec fresh start left flat prices; the migration and every fresh install fix that. */
    public function test_flat_plans_move_to_an_agency_fee_plus_a_price_per_agent(): void
    {
        $this->assertSame(AgencyPlan::FLAT, AgencyPlan::query()->where('slug', 'starter')->value('pricing_model')); // as the seeder leaves them
        (require base_path('database/migrations/2027_06_01_000100_agency_fee_and_per_agent_pricing.php'))->up();
        $starter = AgencyPlan::query()->where('slug', 'starter')->firstOrFail();
        $this->assertSame([AgencyPlan::PER_AGENCY, 10000, 0, 9900], [$starter->pricing_model, $starter->monthly_price_cents, $starter->included_agents, $starter->extra_agent_monthly_cents]);
        // 10 agents on Starter: $100 + 10 × $99 a month, before GST.
        $this->assertSame(10000 + 10 * 9900, app(PlanPricing::class)->quote($starter, BillingInterval::Month, 10, false)['subtotal_cents']);

        // HQ's own prices are kept; only an agency fee still at the old $50 default becomes $100.
        $starter->forceFill(['monthly_price_cents' => 5000, 'extra_agent_monthly_cents' => 12000])->save();
        AgencyPlan::query()->where('slug', 'pro')->update(['monthly_price_cents' => 8000]);
        (require base_path('database/migrations/2027_06_01_000100_agency_fee_and_per_agent_pricing.php'))->up();
        $this->assertSame([10000, 12000], [AgencyPlan::query()->where('slug', 'starter')->value('monthly_price_cents'), AgencyPlan::query()->where('slug', 'starter')->value('extra_agent_monthly_cents')]);
        $this->assertSame(8000, AgencyPlan::query()->where('slug', 'pro')->value('monthly_price_cents'));
    }

    public function test_a_fresh_install_is_priced_per_agency_and_agent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(0, AgencyPlan::query()->forAgencies()->where('pricing_model', '!=', AgencyPlan::PER_AGENCY)->count());
        $this->assertSame(10000, AgencyPlan::query()->where('slug', 'network')->value('monthly_price_cents'));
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
