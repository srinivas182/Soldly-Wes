<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\Agency\Subscriptions\StripePlanSync;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Network\Models\AgentSite;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Website tiers (Sprint 30.1): flat, per agent, or per agency with extra agents; the SRE feed. */
class WebsiteTierPricingTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    private AgencyPlan $perAgent;

    private AgencyPlan $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->create();
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();

        $this->perAgent = AgencyPlan::query()->where('slug', 'starter')->firstOrFail();
        $this->perAgent->update(['pricing_model' => AgencyPlan::PER_AGENT, 'monthly_price_cents' => 4900, 'yearly_price_cents' => 49000, 'sre_feed_monthly_cents' => 1000, 'sre_feed_yearly_cents' => 10000]);
        $this->team = AgencyPlan::query()->where('slug', 'pro')->firstOrFail();
        $this->team->update(['pricing_model' => AgencyPlan::PER_AGENCY, 'included_agents' => 2, 'monthly_price_cents' => 19900, 'yearly_price_cents' => 199000,
            'extra_agent_monthly_cents' => 2900, 'extra_agent_yearly_cents' => 29000, 'sre_feed_monthly_cents' => 5000, 'sre_feed_yearly_cents' => 50000]);
    }

    /** An agent in the agency, with their website switched on or off. */
    private function agent(bool $site = true, AgencyRole $role = AgencyRole::Agent): User
    {
        $user = User::factory()->memberOf($this->agency, $role)->create();
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $user->id, 'slug' => 'a'.$user->id, 'published' => $site, 'languages' => ['English']]);

        return $user;
    }

    private function subscription(): AgencySubscription
    {
        return AgencySubscription::query()->where('agency_id', $this->agency->id)->sole();
    }

    /** A subscription Stripe is billing, with its plan item. */
    private function live(AgencyPlan $plan): AgencySubscription
    {
        app(AgencyBilling::class)->startTrial($this->agency, $plan, BillingInterval::Month);
        $sub = $this->subscription();
        $sub->forceFill(['status' => SubscriptionStatus::Active, 'stripe_subscription_id' => 'sub_1', 'stripe_item_id' => 'si_base'])->save();
        $this->agency->forceFill(['stripe_customer_id' => 'cus_1'])->save();

        return $sub->refresh();
    }

    private function fakeStripe(): void
    {
        $n = 0;
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_1']),
            'api.stripe.com/v1/products' => Http::response(['id' => 'prod_1']),
            'api.stripe.com/v1/prices' => function () use (&$n) {
                $n++;

                return Http::response(['id' => 'price_'.$n]);
            },
            'api.stripe.com/v1/prices/*' => Http::response(['id' => 'price_old']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_sub']),
            'api.stripe.com/v1/subscription_items' => Http::response(['id' => 'si_new']),
            'api.stripe.com/v1/subscription_items/*' => Http::response(['id' => 'si_x']),
            'api.stripe.com/v1/subscriptions/*' => Http::response(['id' => 'sub_1']),
        ]);
    }

    public function test_only_active_agents_with_their_website_on_are_billed(): void
    {
        $this->agent();
        $this->agent();
        $this->agent(site: false);
        $this->agent(role: AgencyRole::Assistant);
        $this->agent(role: AgencyRole::Admin);
        $suspended = $this->agent();
        AgencyMembership::query()->where('user_id', $suspended->id)->update(['status' => MembershipStatus::Removed->value]);

        $this->assertSame(2, app(PlanPricing::class)->billableAgents($this->agency));
    }

    public function test_quotes_for_each_way_of_charging(): void
    {
        $pricing = app(PlanPricing::class);
        $flat = AgencyPlan::query()->where('slug', 'network')->firstOrFail();

        $this->assertSame($flat->monthly_price_cents, $pricing->quote($flat, BillingInterval::Month, 12, false)['subtotal_cents']);
        $this->assertSame(4900, $pricing->quote($this->perAgent, BillingInterval::Month, 0, false)['subtotal_cents']);
        $this->assertSame(4900 * 4 + 1000 * 4, $pricing->quote($this->perAgent, BillingInterval::Month, 4, true)['subtotal_cents']);
        $this->assertSame(19900, $pricing->quote($this->team, BillingInterval::Month, 2, false)['subtotal_cents']);
        $this->assertSame(199000 + 29000 * 3 + 50000, $pricing->quote($this->team, BillingInterval::Year, 5, true)['subtotal_cents']);
        $this->assertSame(['base' => 1, 'extra_agent' => 3, 'sre_feed' => 0], $pricing->quantities($this->team, 5, false));
    }

    public function test_checkout_sends_each_part_of_the_price(): void
    {
        $this->fakeStripe();
        $this->agent();
        $this->agent();
        $this->agent();
        $this->agency->forceFill(['sre_feed' => true])->save();
        app(AgencyBilling::class)->startTrial($this->agency, $this->team, BillingInterval::Month);

        app(AgencyBilling::class)->checkout($this->agency->refresh(), 'https://x.test/ok', 'https://x.test/back');

        $team = $this->team->refresh();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions')
            && count($r['line_items']) === 3
            && $r['line_items'][0] === ['price' => $team->stripe_monthly_price_id, 'quantity' => 1]
            && $r['line_items'][1] === ['price' => $team->stripe_component_prices['extra_agent_month']['id'], 'quantity' => 1]
            && $r['line_items'][2] === ['price' => $team->stripe_component_prices['sre_feed_month']['id'], 'quantity' => 1]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/prices') && ($r['metadata']['component'] ?? null) === 'extra_agent' && $r['unit_amount'] === 2900 + 290); // plus GST (Sprint 38.4)
    }

    public function test_a_flat_plan_checks_out_exactly_as_before(): void
    {
        $this->fakeStripe();
        $this->agent();
        $this->agent();
        app(AgencyBilling::class)->startTrial($this->agency, AgencyPlan::query()->where('slug', 'network')->firstOrFail(), BillingInterval::Month);

        app(AgencyBilling::class)->checkout($this->agency->refresh(), 'https://x.test/ok', 'https://x.test/back');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && count($r['line_items']) === 1 && $r['line_items'][0]['quantity'] === 1);
    }

    public function test_a_new_agent_website_changes_the_per_agent_quantity(): void
    {
        $this->live($this->perAgent);
        $this->fakeStripe();

        $this->agent();
        $this->agent();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscription_items/si_base') && (int) $r['quantity'] === 2 && $r['proration_behavior'] === 'create_prorations');
        $this->assertSame(2, $this->subscription()->billed_agents);
        $this->assertSame(4900 * 2, $this->subscription()->priceCents());
    }

    public function test_extra_agents_and_the_sre_feed_add_and_remove_stripe_items(): void
    {
        $this->live($this->team);
        $this->agent();
        $this->agent();
        $this->fakeStripe();

        $third = $this->agent();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscription_items') && $r['subscription'] === 'sub_1' && (int) $r['quantity'] === 1);
        $this->assertSame(['id' => 'si_new', 'quantity' => 1], $this->subscription()->stripe_items['extra_agent']);

        $this->actingAs($this->principal)->put('/agency/billing/sre-feed', ['sre_feed' => true])->assertSessionHas('status', 'sre-feed-on');
        $this->assertTrue($this->agency->refresh()->sre_feed);
        $this->assertArrayHasKey('sre_feed', $this->subscription()->stripe_items);
        $this->assertSame(19900 + 2900 + 5000, $this->subscription()->priceCents());

        // Switching the third agent's website off removes the extra agent.
        AgentSite::query()->where('user_id', $third->id)->sole()->update(['published' => false]);
        $this->assertArrayNotHasKey('extra_agent', $this->subscription()->stripe_items);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/subscription_items/si_new'));
    }

    public function test_changing_plan_moves_every_item_to_the_new_prices(): void
    {
        $this->live($this->perAgent);
        $this->fakeStripe();
        $this->agent();
        $this->agent();
        $this->agent();

        app(AgencyBilling::class)->changePlan($this->agency->refresh(), $this->team, BillingInterval::Month, $this->principal);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions/sub_1') && (int) $r['items'][0]['quantity'] === 1);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscription_items') && (int) $r['quantity'] === 1);
        $this->assertSame(19900 + 2900, $this->subscription()->refresh()->priceCents());
    }

    public function test_stripe_webhooks_keep_the_extra_items(): void
    {
        $this->fakeStripe();
        app(AgencyBilling::class)->startTrial($this->agency, $this->team, BillingInterval::Month);
        $this->agency->forceFill(['stripe_customer_id' => 'cus_1'])->save();
        $base = app(StripePlanSync::class)->price($this->team, BillingInterval::Month);
        $extra = app(StripePlanSync::class)->componentPrice($this->team, PlanPricing::EXTRA_AGENT, BillingInterval::Month);

        app(AgencyBilling::class)->sync([
            'id' => 'sub_9', 'customer' => 'cus_1', 'status' => 'active', 'cancel_at_period_end' => false,
            'items' => ['data' => [
                ['id' => 'si_extra', 'quantity' => 2, 'price' => ['id' => $extra]],
                ['id' => 'si_plan', 'quantity' => 1, 'price' => ['id' => $base], 'current_period_end' => now()->addMonth()->getTimestamp()],
            ]],
        ]);

        $sub = $this->subscription();
        $this->assertSame('si_plan', $sub->stripe_item_id);
        $this->assertSame($this->team->id, $sub->agency_plan_id);
        $this->assertSame(['id' => 'si_extra', 'quantity' => 2], $sub->stripe_items['extra_agent']);
    }

    public function test_the_billing_page_shows_the_price_part_by_part(): void
    {
        app(AgencyBilling::class)->startTrial($this->agency, $this->team, BillingInterval::Month);
        $this->agent();
        $this->agent();
        $this->agent();

        $this->actingAs($this->principal)->get('/agency/billing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/billing')
            ->where('agents', 3)
            ->where('sre_feed', false)
            ->where('subscription.price_cents', 19900 + 2900)
            ->where('subscription.quote.lines.1.component', 'extra_agent')
            ->where('plans.1.pricing_model', 'per_agency'));
    }

    public function test_only_principals_can_switch_the_sre_feed(): void
    {
        app(AgencyBilling::class)->startTrial($this->agency, $this->team, BillingInterval::Month);
        $agent = $this->agent();

        $this->actingAs($agent)->put('/agency/billing/sre-feed', ['sre_feed' => true])->assertForbidden();
        $this->assertFalse($this->agency->refresh()->sre_feed);
    }

    public function test_admin_sets_a_tier_and_its_prices(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $plan = AgencyPlan::query()->where('slug', 'network')->firstOrFail();
        $base = ['name' => 'Network', 'summary' => 'Groups', 'monthly_price' => '299', 'yearly_price' => '2990', 'trial_days' => 14,
            'features' => ['Everything'], 'highlighted' => false, 'active' => true];

        $this->actingAs($admin)->put("/admin/pricing/plans/{$plan->id}", [...$base, 'pricing_model' => 'per_agency'])
            ->assertSessionHasErrors(['included_agents']);

        $this->actingAs($admin)->put("/admin/pricing/plans/{$plan->id}", [...$base, 'pricing_model' => 'per_agency', 'included_agents' => 5,
            'extra_agent_monthly_price' => '39', 'extra_agent_yearly_price' => '390', 'sre_feed_monthly_price' => '49.50', 'sre_feed_yearly_price' => '495'])
            ->assertSessionHas('status', 'plan-saved');

        $plan->refresh();
        $this->assertSame('per_agency', $plan->pricing_model);
        $this->assertSame(5, $plan->included_agents);
        $this->assertSame(3900, $plan->extra_agent_monthly_cents);
        $this->assertSame(4950, $plan->sre_feed_monthly_cents);

        // Back to per agent: the extra-agent price no longer applies.
        $this->actingAs($admin)->put("/admin/pricing/plans/{$plan->id}", [...$base, 'pricing_model' => 'per_agent', 'included_agents' => 5, 'extra_agent_monthly_price' => '39'])
            ->assertSessionHas('status', 'plan-saved');
        $this->assertNull($plan->refresh()->included_agents);
        $this->assertSame(0, $plan->extra_agent_monthly_cents);
    }

    public function test_the_daily_check_recounts_agents(): void
    {
        app(AgencyBilling::class)->startTrial($this->agency, $this->perAgent, BillingInterval::Month);
        $user = User::factory()->create();
        // Added behind the model's back: only the daily check sees it.
        DB::table('agency_user')->insert(['agency_id' => $this->agency->id, 'user_id' => $user->id, 'role' => 'agent', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agent_sites')->insert(['agency_id' => $this->agency->id, 'user_id' => $user->id, 'slug' => 'quiet', 'published' => true, 'languages' => '["English"]', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('soldly:subscriptions:sync-agents')->assertSuccessful();

        $this->assertSame(1, $this->subscription()->billed_agents);
    }
}
