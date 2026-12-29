<?php

namespace Tests\Feature\Plans;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Marketing\AgentPricing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\SoloPlans;
use App\Domain\Marketplace\VendorReports;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 69.1 (owner, 29 Dec 2026): plans for licensed agents who trade in their own name. */
class SoloPlansTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
        app(AgentPricing::class)->apply();
    }

    public function test_the_three_solo_plans_are_added_for_one_person_each(): void
    {
        $solo = AgencyPlan::query()->forSolo()->ordered()->get();

        $this->assertSame(['solo-start', 'solo-pro', 'solo-max'], $solo->pluck('slug')->all());
        $this->assertSame([6900, 11900, 16900], $solo->pluck('monthly_price_cents')->all());
        $this->assertSame([69000, 119000, 169000], $solo->pluck('yearly_price_cents')->all());
        foreach ($solo as $plan) {
            $this->assertTrue($plan->isSolo());
            $this->assertTrue($plan->active);
            $this->assertSame(1, $plan->max_members);
            $this->assertSame(1, $plan->max_offices);
            $this->assertSame(AgencyPlan::FLAT, $plan->pricing_model);
            $this->assertStringNotContainsString(':brand', implode(' ', $plan->features));
        }
        $this->assertTrue((bool) $solo->firstWhere('slug', 'solo-pro')?->highlighted);
        $this->assertSame('solo', $solo->first()?->toPublicArray()['audience']);
        $this->assertSame(['starter', 'pro', 'network'], AgencyPlan::query()->forAgencies()->ordered()->pluck('slug')->all());
    }

    public function test_each_solo_plan_leaves_out_what_it_should(): void
    {
        $agency = Agency::factory()->create();
        User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($agency, AgencyPlan::query()->where('slug', 'solo-start')->firstOrFail(), BillingInterval::Month);
        $tools = app(AgentTools::class);

        $this->assertFalse($tools->planDefault($agency->id, 'newsletters'));
        $this->assertFalse($tools->planDefault($agency->id, 'crm'));
        $this->assertTrue($tools->planDefault($agency->id, 'website'));
        $this->assertTrue($tools->planDefault($agency->id, 'contacts'));
        $this->assertSame(SoloPlans::TOOLS_OFF['solo-max'], app(Settings::class)->get('agent_tools.off_by_plan')['solo-max']);
        $this->assertContains('solo-pro', OwnDomains::PLANS);
        $this->assertContains('solo-max', VendorReports::PLANS);
        $this->assertNotContains('solo-start', OwnDomains::PLANS);
    }

    public function test_a_solo_plan_has_room_for_one_person_and_says_how_to_grow(): void
    {
        $agency = Agency::factory()->create();
        User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($agency, AgencyPlan::query()->where('slug', 'solo-pro')->firstOrFail(), BillingInterval::Month);

        $this->assertFalse(app(PlanLimits::class)->canAddMember($agency->fresh()));
        try {
            app(PlanLimits::class)->assertCanAddMember($agency->fresh());
            $this->fail('A second member was allowed on a solo plan.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('move to an agency plan in Billing', $e->errors()['email'][0]);
        }
    }

    public function test_agency_pages_list_agency_plans_only(): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->has('plans', 3)->where('plans.0.audience', 'agency'));
        $this->get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page->has('plans', 3));
        $this->get('/agencies/join')->assertInertia(fn (AssertableInertia $page) => $page->has('plans', 3));
        $this->get('/go-independent')->assertInertia(fn (AssertableInertia $page) => $page->where('plans.0.slug', 'solo-start'));
    }

    public function test_an_agency_cannot_sign_up_on_a_solo_plan_through_the_agency_form(): void
    {
        $this->post('/agencies/join', ['plan' => 'solo-start', 'interval' => 'month'])->assertSessionHasErrors('plan');
    }

    public function test_billing_offers_solo_plans_and_agency_plans_to_a_solo_agent_but_only_agency_plans_to_an_agency(): void
    {
        $solo = Agency::factory()->create();
        $soloUser = User::factory()->memberOf($solo, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($solo, AgencyPlan::query()->where('slug', 'solo-start')->firstOrFail(), BillingInterval::Month);
        $this->actingAs($soloUser)->withSession(['current_agency_id' => $solo->id])->get('/agency/billing')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('plans.0.slug', 'solo-start')->has('plans', 6));

        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($agency, AgencyPlan::query()->where('slug', 'pro')->firstOrFail(), BillingInterval::Month);
        $this->actingAs($principal)->withSession(['current_agency_id' => $agency->id])->get('/agency/billing')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('plans', 3));
    }
}
