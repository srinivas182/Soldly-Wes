<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Notifications\PricesNowPlusGst;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\Agency\Subscriptions\StripePlanSync;
use App\Domain\Billing\Gst;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 38.4: plan prices are before GST; HQ sets the rate; Stripe charges GST on top. */
class PlansPlusGstTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    private AgencyPlan $starter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->create(['stripe_customer_id' => 'cus_1']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->starter = AgencyPlan::query()->where('slug', 'starter')->firstOrFail();
        // The owner's prices (14 Dec 2026): $50 for the agency plus $99 per agent, before GST.
        $this->starter->update(['pricing_model' => AgencyPlan::PER_AGENCY, 'included_agents' => 0, 'monthly_price_cents' => 5000, 'yearly_price_cents' => 50000,
            'extra_agent_monthly_cents' => 9900, 'extra_agent_yearly_cents' => 99000, 'sre_feed_monthly_cents' => 0, 'sre_feed_yearly_cents' => 0]);
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        AgentSite::query()->create(['agency_id' => $this->agency->id, 'user_id' => $agent->id, 'slug' => 'a1', 'published' => true, 'languages' => ['English']]);
    }

    private function fakeStripe(): void
    {
        $n = 0;
        Http::fake([
            'api.stripe.com/v1/products' => Http::response(['id' => 'prod_1']),
            'api.stripe.com/v1/prices' => function () use (&$n) {
                $n++;

                return Http::response(['id' => 'price_new_'.$n]);
            },
            'api.stripe.com/v1/prices/*' => Http::response(['id' => 'price_old']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_sub']),
            'api.stripe.com/v1/subscriptions/*' => Http::response(['id' => 'sub_1']),
        ]);
    }

    /** A paying subscription on the prices from before this sprint. */
    private function oldSubscriber(): AgencySubscription
    {
        app(AgencyBilling::class)->startTrial($this->agency, $this->starter, BillingInterval::Month);
        $sub = AgencySubscription::query()->where('agency_id', $this->agency->id)->sole();
        $sub->forceFill(['status' => SubscriptionStatus::Active, 'stripe_subscription_id' => 'sub_1', 'stripe_item_id' => 'si_base', 'billed_agents' => 1,
            'stripe_items' => ['base' => ['id' => 'si_base', 'quantity' => 1], 'extra_agent' => ['id' => 'si_agents', 'quantity' => 1]],
            'current_period_ends_at' => now()->addDays(9)])->save();

        return $sub->refresh();
    }

    public function test_gst_maths_follow_the_rate_hq_sets(): void
    {
        $this->assertSame(10.0, Gst::percent());
        $this->assertSame(14900 + 1490, Gst::add(14900));
        $this->assertSame(1490, Gst::includedIn(16390));

        app(Settings::class)->set(Gst::SETTING, 15);
        $this->assertSame(2235, Gst::on(14900));
        $this->assertSame(2235, Gst::includedIn(17135));

        config(['soldly.legal.gst_registered' => false]);
        $this->assertSame(14900, Gst::add(14900));
    }

    public function test_the_calculator_example_is_149_plus_gst(): void
    {
        $quote = app(PlanPricing::class)->quote($this->starter, BillingInterval::Month, 1, false);

        $this->assertSame(14900, $quote['subtotal_cents']);
        $this->assertSame(1490, $quote['gst_cents']);
        $this->assertSame(16390, $quote['total_cents']);
        $this->assertSame(10.0, $quote['gst_percent']);
    }

    public function test_stripe_prices_add_gst_for_new_subscribers(): void
    {
        $this->fakeStripe();
        app(AgencyBilling::class)->startTrial($this->agency, $this->starter, BillingInterval::Month);

        app(AgencyBilling::class)->checkout($this->agency->refresh(), 'https://x.test/ok', 'https://x.test/back');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/prices') && ! isset($r['metadata']['component']) && $r['unit_amount'] === 5500
            && $r['recurring']['interval'] === 'month' && $r['metadata']['gst_percent'] === '10');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/prices') && ($r['metadata']['component'] ?? null) === 'extra_agent' && $r['unit_amount'] === 10890);
    }

    public function test_a_changed_rate_makes_new_stripe_prices(): void
    {
        $this->fakeStripe();
        $sync = app(StripePlanSync::class);
        $first = $sync->price($this->starter, BillingInterval::Month);
        $this->assertSame($first, $sync->price($this->starter->refresh(), BillingInterval::Month));

        app(Settings::class)->set(Gst::SETTING, 12.5);

        $this->assertNotSame($first, $sync->price($this->starter->refresh(), BillingInterval::Month));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/prices') && $r['unit_amount'] === 5625);
    }

    public function test_old_prices_are_still_recognised_by_their_metadata(): void
    {
        $sync = app(StripePlanSync::class);

        $this->assertSame([$this->starter->id, BillingInterval::Year], (function () use ($sync) {
            [$plan, $interval] = $sync->fromPrice('price_archived', ['metadata' => ['plan' => 'starter'], 'recurring' => ['interval' => 'year']]) ?? [null, null];

            return [$plan?->id, $interval];
        })());
        $this->assertSame('extra_agent', $sync->componentFromPrice('price_archived_2', ['metadata' => ['plan' => 'starter', 'component' => 'extra_agent']]));
        $this->assertNull($sync->fromPrice('price_unknown'));
    }

    public function test_hq_moves_existing_subscribers_from_their_next_bill(): void
    {
        $this->fakeStripe();
        $sub = $this->oldSubscriber();
        $this->assertTrue($sub->onOldPrices());
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $hq = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $hq->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('gst.percent', 10)->has('gst.old_prices', 1));
        $hq->post('/admin/pricing/gst/move')->assertRedirect()->assertSessionHas('status', 'gst-moved');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions/sub_1') && $r['proration_behavior'] === 'none'
            && $r['items'][0]['id'] === 'si_base' && $r['items'][1]['id'] === 'si_agents' && count($r['items']) === 2);
        $sub->refresh();
        $this->assertSame(10.0, $sub->gst_percent);
        $this->assertFalse($sub->onOldPrices());
        Notification::assertSentTo($this->principal, PricesNowPlusGst::class, function (PricesNowPlusGst $n) {
            $mail = implode("\n", $n->toMail($this->principal)->introLines);

            return str_contains($mail, '$149.00 + GST of 10% ($14.90) = $163.90 a month') && str_contains($mail, 'Nothing is charged now');
        });

        // Moving again does nothing: nobody is left on older prices.
        $hq->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->has('gst.old_prices', 0));
    }

    public function test_hq_sets_the_rate(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/pricing/gst', ['gst_percent' => '12.5'])->assertSessionHas('status', 'gst-saved');

        $this->assertSame(12.5, Gst::percent());
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/pricing/gst', ['gst_percent' => '80'])->assertSessionHasErrors('gst_percent');
    }

    public function test_the_billing_page_shows_the_price_plus_gst(): void
    {
        app(AgencyBilling::class)->startTrial($this->agency, $this->starter, BillingInterval::Month);
        AgencySubscription::query()->where('agency_id', $this->agency->id)->update(['billed_agents' => 1]);

        $this->actingAs($this->principal)->get('/agency/billing')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('gstPercent', 10)
            ->where('subscription.price_cents', 14900)
            ->where('subscription.old_prices', false)
            ->where('subscription.quote.gst_cents', 1490)
            ->where('subscription.quote.total_cents', 16390));
    }
}
