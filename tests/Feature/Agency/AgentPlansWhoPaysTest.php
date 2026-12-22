<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Notifications\TeamInvitation as TeamInvitationEmail;
use App\Domain\Agency\Onboarding\TeamInvitations;
use App\Domain\Agency\Seats\AgentSeats;
use App\Domain\Agency\Seats\AgentSeatSubscription;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\Handlers\SubscriptionChanged;
use App\Domain\Marketing\AgentPricing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Network\Models\AgentSite;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 51.5 (owner 21 Dec 2026: "Agency chooses who pays"): each agent's plan, paid by the agency or the agent. */
class AgentPlansWhoPaysTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
        app(AgentPricing::class)->apply(); // $100 for the agency, then Starter $99, Pro $149, Network $249 per agent
        Notification::fake();
        $this->agency = Agency::factory()->create();
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Jess Principal']);
        app(AgencyBilling::class)->startTrial($this->agency, $this->plan('pro'), BillingInterval::Month);
    }

    private function plan(string $slug): AgencyPlan
    {
        return AgencyPlan::query()->where('slug', $slug)->firstOrFail();
    }

    private function agent(string $name): User
    {
        $user = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => $name]);
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $user->id, 'slug' => 'a'.$user->id, 'published' => true, 'languages' => ['English']]);

        return $user;
    }

    private function member(User $user): AgencyMembership
    {
        return AgencyMembership::query()->where('agency_id', $this->agency->id)->where('user_id', $user->id)->sole();
    }

    private function subscription(): AgencySubscription
    {
        return AgencySubscription::query()->where('agency_id', $this->agency->id)->sole();
    }

    public function test_the_principal_sets_each_agents_plan_and_who_pays_and_the_bill_follows(): void
    {
        $sam = $this->agent('Sam Reid');
        $aisha = $this->agent('Aisha Patel');
        $ben = $this->agent('Ben Carter');

        $this->actingAs($this->principal)->get('/agency/team')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->has('seats', 4) // the principal too: principals can list and sell
            ->where('seats.1.plan', 'pro')
            ->where('seats.1.paid_by', 'agency')
            ->where('agentPlans', [['slug' => 'starter', 'name' => 'Starter', 'price_cents' => 9900], ['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 14900], ['slug' => 'network', 'name' => 'Network', 'price_cents' => 24900]])
            ->where('trial', true));

        $this->actingAs($this->principal)->put("/agency/team/members/{$this->member($sam)->id}/plan", ['plan' => 'network', 'paid_by' => 'agency'])
            ->assertSessionHas('status', 'Saved. It’s on your agency’s bill.');
        $this->actingAs($this->principal)->put("/agency/team/members/{$this->member($aisha)->id}/plan", ['plan' => 'starter', 'paid_by' => 'agent'])
            ->assertSessionHas('status', 'Saved. Aisha Patel will be asked to add their card.');

        // The agency pays: $100 + Ben on Pro $149 + Sam on Network $249. Aisha pays for herself.
        $quote = app(PlanPricing::class)->quoteFor($this->agency->refresh(), $this->plan('pro'), BillingInterval::Month, false);
        $this->assertSame(10000 + 14900 + 24900, $quote['subtotal_cents']);
        $this->assertSame(['Pro: agency fee', 'Agents', 'Network agents'], array_column($quote['lines'], 'label'));
        $this->assertSame(2, $this->subscription()->billed_agents);
        $this->assertSame(['base' => 1, 'extra_agent' => 1, 'sre_feed' => 0, 'agents:starter' => 0, 'agents:network' => 1], app(PlanPricing::class)->quantitiesFor($this->agency, $this->plan('pro'), false));
        $this->assertSame('unpaid', AgentSeatSubscription::query()->where('user_id', $aisha->id)->sole()->status);

        $this->actingAs($this->principal)->get('/agency/billing')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('subscription.quote.subtotal_cents', 10000 + 14900 + 24900)->where('agentsPayingThemselves', 1));

        // Tools follow each agent's plan: Starter leaves out paid ads (HQ's switch), Network has them.
        $this->assertFalse(app(AgentTools::class)->enabled($this->agency->id, $aisha->id, 'ads'));
        $this->assertTrue(app(AgentTools::class)->enabled($this->agency->id, $sam->id, 'ads'));
        $this->assertTrue(app(AgentTools::class)->enabled($this->agency->id, $ben->id, 'ads'));

        // Only the principal chooses, and only plans offered to agents.
        $this->actingAs($sam)->put("/agency/team/members/{$this->member($sam)->id}/plan", ['plan' => 'starter', 'paid_by' => 'agency'])->assertForbidden();
        AgencyPlan::query()->create(['slug' => 'bespoke', 'name' => 'Bespoke', 'summary' => 'On application.', 'features' => [], 'monthly_price_cents' => 0, 'yearly_price_cents' => 0, 'active' => true, 'price_on_application' => true]);
        $this->actingAs($this->principal)->put("/agency/team/members/{$this->member($ben)->id}/plan", ['plan' => 'bespoke', 'paid_by' => 'agency'])->assertSessionHasErrors('plan');
    }

    public function test_an_agent_who_pays_adds_their_card_and_their_tools_pause_after_the_trial_until_they_do(): void
    {
        $aisha = $this->agent('Aisha Patel');
        app(AgentSeats::class)->set($this->agency, $this->member($aisha), $this->plan('pro'), AgencyMembership::PAID_BY_AGENT, $this->principal);
        $this->assertFalse(app(AgentSeats::class)->unpaid($this->agency->id, $aisha->id), 'Free during the trial.');

        $this->actingAs($aisha)->get('/agent/my-plan')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('areas/agent/my-plan')->where('paidBy', 'agent')->where('plan.name', 'Pro')->where('plan.price_cents', 14900)
            ->where('status', 'unpaid')->where('paused', false)->where('trialEnds', fn (?string $d) => $d !== null));

        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_aisha']),
            'api.stripe.com/v1/products' => Http::response(['id' => 'prod_1']),
            'api.stripe.com/v1/prices' => Http::response(['id' => 'price_pro_agent']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_agent']),
        ]);
        $this->actingAs($aisha)->post('/agent/my-plan/checkout')->assertRedirect('https://checkout.stripe.com/c/pay/cs_agent');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && $r['line_items'][0]['price'] === 'price_pro_agent'
            && $r['subscription_data']['metadata']['agent_seat_id'] !== '' && isset($r['subscription_data']['trial_end']));

        // The trial ends without a card: her plan's tools pause.
        $this->subscription()->forceFill(['status' => SubscriptionStatus::Active])->save();
        cache()->flush();
        $this->assertTrue(app(AgentSeats::class)->unpaid($this->agency->id, $aisha->id));
        $this->assertFalse(app(AgentTools::class)->enabled($this->agency->id, $aisha->id, 'copilot'));

        // Stripe says she paid.
        $seat = AgentSeatSubscription::query()->where('user_id', $aisha->id)->sole();
        $event = new StripeEvent(['type' => 'customer.subscription.updated', 'payload' => ['data' => ['object' => [
            'id' => 'sub_aisha', 'status' => 'active', 'customer' => 'cus_aisha', 'current_period_end' => now()->addMonth()->getTimestamp(),
            'metadata' => ['agent_seat_id' => (string) $seat->id], 'items' => ['data' => []],
        ]]]]);
        app(SubscriptionChanged::class)->handle($event);
        $this->assertSame('active', $seat->refresh()->status);
        $this->assertSame('sub_aisha', $seat->stripe_subscription_id);
        $this->assertFalse(app(AgentSeats::class)->unpaid($this->agency->id, $aisha->id));
        $this->assertTrue(app(AgentTools::class)->enabled($this->agency->id, $aisha->id, 'copilot'));

        // The agency takes it back: her own subscription ends.
        Http::fake(['api.stripe.com/v1/subscriptions/*' => Http::response(['id' => 'sub_aisha', 'status' => 'canceled'])]);
        app(AgentSeats::class)->set($this->agency, $this->member($aisha), $this->plan('pro'), AgencyMembership::PAID_BY_AGENCY, $this->principal);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_aisha'));
        $this->assertNull(AgentSeatSubscription::query()->where('user_id', $aisha->id)->first());
    }

    public function test_flat_and_per_agent_plans_keep_one_plan_for_everyone(): void
    {
        $this->plan('pro')->update(['pricing_model' => AgencyPlan::FLAT]);
        $this->assertSame([], app(AgentSeats::class)->plans($this->plan('pro')->refresh())->all());
        $sam = $this->agent('Sam Reid');
        $this->actingAs($this->principal)->get('/agency/team')->assertInertia(fn (AssertableInertia $p) => $p->where('agentPlans', []));
        $this->actingAs($this->principal)->put("/agency/team/members/{$this->member($sam)->id}/plan", ['plan' => 'network', 'paid_by' => 'agency'])->assertSessionHasErrors('plan');
    }

    /** Sprint 53.6 (owner, 22 Dec 2026): the agency chooses, for agents who join, that each agent pays their own plan. */
    public function test_agents_who_join_an_agency_where_agents_pay_are_set_up_to_pay_their_own(): void
    {
        $this->actingAs($this->principal)->get('/agency/team')->assertInertia(fn (AssertableInertia $p) => $p->where('agentsPay', 'agency'));
        $this->actingAs($this->principal)->put('/agency/team/agents-pay', ['agents_pay' => 'agent'])
            ->assertSessionHas('status', 'Saved. Agents who join from now on pay for their own plan.');
        $this->assertSame('agent', $this->agency->refresh()->agents_pay);

        // The invitation tells the agent who pays and what (Sprint 53.6).
        $invite = new AgencyInvitation(['email' => 'new@example.com.au', 'role' => AgencyRole::Agent]);
        $invite->setRelation('agency', $this->agency);
        $invite->setRelation('inviter', $this->principal);
        $lines = implode(' ', (new TeamInvitationEmail($invite, 'token'))->toMail(new \stdClass)->introLines);
        $this->assertStringContainsString('as an agent.', $lines);
        $this->assertStringContainsString('each agent pays for their own plan. You\'ll be on Pro. It is free until', $lines);
        $this->assertStringContainsString('you pay $149 a month plus GST with your own card', $lines);

        // An agent and an assistant accept their invitations.
        $agent = User::factory()->create(['email' => 'lee@example.com.au']);
        $assistant = User::factory()->create(['email' => 'max@example.com.au']);
        foreach ([[$agent, AgencyRole::Agent], [$assistant, AgencyRole::Assistant]] as [$user, $role]) {
            $invitation = app(TeamInvitations::class)->invite($this->agency, $user->email, $role, $this->principal);
            app(TeamInvitations::class)->accept($invitation, $user);
        }
        $this->assertSame(AgencyMembership::PAID_BY_AGENT, $this->member($agent)->paid_by);
        $this->assertSame('unpaid', AgentSeatSubscription::query()->where('user_id', $agent->id)->sole()->status);
        $this->assertSame(AgencyMembership::PAID_BY_AGENCY, $this->member($assistant)->paid_by); // assistants are free
        $this->assertFalse(AgentSeatSubscription::query()->where('user_id', $assistant->id)->exists());
        // Free while the agency's trial lasts.
        $this->assertFalse(app(AgentSeats::class)->unpaid($this->agency->id, $agent->id));

        // Back to the agency paying: agents already on the team keep their setting.
        $this->actingAs($this->principal)->put('/agency/team/agents-pay', ['agents_pay' => 'agency'])->assertSessionHasNoErrors();
        $this->assertSame(AgencyMembership::PAID_BY_AGENT, $this->member($agent)->paid_by);
        $this->actingAs($this->principal)->put('/agency/team/agents-pay', ['agents_pay' => 'nobody'])->assertSessionHasErrors('agents_pay');
        $this->actingAs($agent)->put('/agency/team/agents-pay', ['agents_pay' => 'agent'])->assertForbidden();
    }
}
