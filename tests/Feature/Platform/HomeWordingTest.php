<?php

namespace Tests\Feature\Platform;

use App\Domain\Marketing\AgentPricing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Showcase\AgencyFaqs;
use App\Support\Brand;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 65.1: the owner's home page wording, with every number still coming from Admin. */
class HomeWordingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
        app(AgentPricing::class)->apply();
    }

    public function test_faq_prices_come_from_the_price_list(): void
    {
        $faqs = collect(app(AgencyFaqs::class)->all())->pluck('answer', 'question');
        $cost = $faqs['How much does '.Brand::name().' cost?'];
        $this->assertSame('Plans start at $99 per agent a month, plus a $100 monthly agency fee. Agents working on their own can choose a solo plan from $69 a month. Prices exclude GST.', $cost);
        $this->assertStringContainsString('14-day free trial', $faqs['Is there a contract or setup fee?']);
        $this->assertStringContainsString('20% of every monthly fee', $faqs['Can I earn by referring other agencies?']);
        $this->assertStringContainsString('until the end of the month or year you have paid for', $faqs['What happens if I cancel?']);
        $this->assertStringStartsWith('Yes. Connect your own realestate.com.au and Domain accounts', $faqs['Can I publish to the portals during my free trial?']);
        $this->assertStringNotContainsString(':', implode(' ', $faqs->map(fn ($a) => preg_replace('/\d:\d|https?:/', '', $a))->all()));

        AgencyPlan::query()->where('slug', 'starter')->update(['extra_agent_monthly_cents' => 12900]);
        $cost = collect(app(AgencyFaqs::class)->all())->pluck('answer', 'question')['How much does '.Brand::name().' cost?'];
        $this->assertStringContainsString('$129 per agent', $cost);
        AgencyPlan::query()->where('slug', 'solo-start')->update(['monthly_price_cents' => 7900]);
        $cost = collect(app(AgencyFaqs::class)->all())->pluck('answer', 'question')['How much does '.Brand::name().' cost?'];
        $this->assertStringContainsString('solo plan from $79 a month', $cost);
    }

    public function test_the_home_page_shows_the_new_heading_and_filled_in_answers(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Build your own agency. Win more sellers.', false)
            ->assertDontSee(':agent_from', false)
            ->assertDontSee(':solo_total', false);
    }

    public function test_old_plan_wording_is_updated_but_hq_edits_are_kept(): void
    {
        $starter = AgencyPlan::query()->where('slug', 'starter')->firstOrFail();
        $starter->forceFill(['summary' => 'Everything to list, sell and run a small agency.', 'features' => [
            'Auto-publish to socialrealestate.ai, plus realestate.com.au and Domain',
            'A website for the agency and every agent, on a sub-domain',
            'A line HQ wrote',
            'Your own private-sale packages, paid to you',
        ]])->save();

        $this->assertGreaterThanOrEqual(1, app(AgentPricing::class)->rewordPlans());

        $starter->refresh();
        $this->assertSame('Everything you need to launch and run your own agency.', $starter->summary);
        $this->assertSame([
            'Seller leads from home owners near you',
            'One-click publishing to realestate.com.au, Domain and socialrealestate.ai',
            'Agency and agent websites on a '.Brand::name().' web address',
            'A line HQ wrote',
        ], $starter->features);
        $this->assertSame(0, app(AgentPricing::class)->rewordPlans());
    }
}
