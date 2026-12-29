<?php

namespace Tests\Feature\MainSite;

use App\Domain\Marketing\AgentPricing;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 69.3 (owner, 29 Dec 2026): the main site speaks to agencies, solo agents and private sellers. */
class ThreeAudiencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'soldsolo.test']);
        $this->seed(AgencyPlanSeeder::class);
        app(AgentPricing::class)->apply();
    }

    public function test_the_home_page_journey_knows_each_audiences_starting_point(): void
    {
        config(['soldly.hq_private_sales' => false]);
        $this->get('/')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('soloFromCents', 6900)
            ->where('sellersOpen', false)
            ->where('sellerFromCents', null)
            ->where('siteBase', 'soldsolo.test'));
    }

    public function test_pricing_has_a_tab_for_each_audience_and_hides_private_sellers_while_closed(): void
    {
        config(['soldly.hq_private_sales' => false]);
        $this->get('/pricing')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'agencies')->has('plans', 3)->has('soloPlans', 3)->where('sellersOpen', false));
        $this->get('/pricing?for=agents')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'agents')->where('soloPlans.0.slug', 'solo-start'));
        $this->get('/pricing?for=sellers')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'agencies')->where('sellerPackages', []));

        config(['soldly.hq_private_sales' => true]);
        $this->get('/pricing?for=sellers')->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'sellers')->where('sellersOpen', true));
    }

    public function test_why_us_has_a_page_for_solo_agents_and_one_for_private_sellers_while_open(): void
    {
        config(['soldly.hq_private_sales' => false]);
        $this->get('/features/solo-agents')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('platform/why-audience')->where('audience', 'agents'));
        $this->get('/features/private-sellers')->assertRedirect('/sell');
        $this->get('/features')->assertInertia(fn (AssertableInertia $p) => $p->where('sellersOpen', false));

        config(['soldly.hq_private_sales' => true]);
        $this->get('/features/private-sellers')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('audience', 'sellers')->where('sellersOpen', true));
    }
}
