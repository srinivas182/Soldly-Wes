<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\Office;
use App\Domain\Agency\Notifications\PaymentFailed;
use App\Domain\Agency\Notifications\SubscriptionPaused;
use App\Domain\Agency\Notifications\TrialEndingSoon;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use App\Domain\Agency\Subscriptions\StripePlanSync;
use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Order;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

class AgencySubscriptionTest extends BillingTestCase
{
    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->create(['legal_name' => 'Harbour Realty Pty Ltd', 'abn' => '51 824 753 556']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        app(AgencyBilling::class)->startTrial($this->agency, $this->plan('pro'), BillingInterval::Month);
        $this->agency->refresh();
    }

    private function plan(string $slug): AgencyPlan
    {
        return AgencyPlan::query()->where('slug', $slug)->firstOrFail();
    }

    private function subscription(): AgencySubscription
    {
        return AgencySubscription::query()->where('agency_id', $this->agency->id)->sole();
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
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_sub']),
            'api.stripe.com/v1/billing_portal/sessions' => Http::response(['url' => 'https://billing.stripe.com/p/session_1']),
            'api.stripe.com/v1/prices/*' => Http::response(['id' => 'price_old', 'active' => false]),
            'api.stripe.com/v1/subscriptions/*' => Http::response(['id' => 'sub_1']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function stripeSubscription(string $price, array $overrides = []): array
    {
        return [
            'id' => 'sub_1',
            'customer' => 'cus_1',
            'status' => 'trialing',
            'cancel_at_period_end' => false,
            'trial_end' => now()->addDays(14)->getTimestamp(),
            'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => $price], 'current_period_end' => now()->addDays(14)->getTimestamp()]]],
            'metadata' => ['agency_id' => (string) $this->agency->id],
            ...$overrides,
        ];
    }

    public function test_adding_a_card_keeps_the_remaining_trial(): void
    {
        $this->fakeStripe();

        $this->actingAs($this->principal)->withHeader('X-Inertia', 'true')->post('http://localhost/agency/billing/checkout')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_sub');

        $this->assertSame('cus_1', $this->agency->refresh()->stripe_customer_id);
        $pro = $this->plan('pro')->refresh();
        $this->assertSame('prod_1', $pro->stripe_product_id);
        $this->assertNotNull($pro->stripe_monthly_price_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/prices') && $r['unit_amount'] === 22900 + 2290 && $r['recurring']['interval'] === 'month' && $r['tax_behavior'] === 'inclusive');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r['mode'] === 'subscription'
            && $r['customer'] === 'cus_1'
            && $r['line_items'][0]['price'] === $pro->stripe_monthly_price_id
            && abs($r['subscription_data']['trial_end'] - $this->subscription()->trial_ends_at->getTimestamp()) < 2
            && ! $r->hasHeader('Stripe-Account'));
    }

    public function test_a_trial_with_less_than_two_days_left_bills_straight_away(): void
    {
        $this->fakeStripe();
        $this->subscription()->forceFill(['trial_ends_at' => now()->addHours(20)])->save();

        app(AgencyBilling::class)->checkout($this->agency->refresh(), 'https://x.test/ok', 'https://x.test/back');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && ! isset($r['subscription_data']['trial_end']));
    }

    public function test_subscription_webhooks_keep_the_subscription_in_step(): void
    {
        $this->fakeStripe();
        $price = app(StripePlanSync::class)->price($this->plan('starter'), BillingInterval::Year);
        $this->agency->forceFill(['stripe_customer_id' => 'cus_1'])->save();

        $this->webhook('customer.subscription.created', $this->stripeSubscription($price))->assertOk();
        $s = $this->subscription();
        $this->assertSame('sub_1', $s->stripe_subscription_id);
        $this->assertSame('si_1', $s->stripe_item_id);
        $this->assertSame('starter', $s->plan->slug);
        $this->assertSame(BillingInterval::Year, $s->interval);
        $this->assertTrue($s->hasCard());

        $this->webhook('customer.subscription.updated', $this->stripeSubscription($price, ['status' => 'active']), 'evt_2')->assertOk();
        $this->assertSame(SubscriptionStatus::Active, $this->subscription()->status);

        $this->webhook('customer.subscription.updated', $this->stripeSubscription($price, ['status' => 'past_due']), 'evt_3')->assertOk();
        $this->assertSame(SubscriptionStatus::PastDue, $this->subscription()->status);
        $this->assertNotNull($this->subscription()->grace_ends_at);

        $this->webhook('customer.subscription.updated', $this->stripeSubscription($price, ['status' => 'active']), 'evt_4')->assertOk();
        $this->assertNull($this->subscription()->grace_ends_at);

        // Events from an agency's own connected account are not about its SoldSolo subscription.
        $this->webhook('customer.subscription.deleted', $this->stripeSubscription($price, ['status' => 'canceled']), 'evt_5', 'acct_agency')->assertOk();
        $this->assertSame(SubscriptionStatus::Active, $this->subscription()->status);

        $this->webhook('customer.subscription.deleted', $this->stripeSubscription($price, ['status' => 'canceled']), 'evt_6')->assertOk();
        $this->assertSame(SubscriptionStatus::Cancelled, $this->subscription()->status);
        $this->assertFalse($this->agency->refresh()->canStartNewListings());
    }

    public function test_changing_plan_is_prorated_and_limits_are_checked(): void
    {
        $this->fakeStripe();
        $this->subscription()->forceFill(['stripe_subscription_id' => 'sub_1', 'stripe_item_id' => 'si_1', 'status' => SubscriptionStatus::Active])->save();

        $this->actingAs($this->principal)->put('http://localhost/agency/billing/plan', ['plan' => 'network', 'interval' => 'year'])->assertSessionHasNoErrors();

        $this->assertSame('network', $this->subscription()->plan->slug);
        $this->assertSame(BillingInterval::Year, $this->subscription()->interval);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions/sub_1') && $r['proration_behavior'] === 'create_prorations' && $r['items'][0]['id'] === 'si_1');

        // Starter allows one office; this agency has two.
        Office::query()->create(['agency_id' => $this->agency->id, 'name' => 'Head office', 'is_head_office' => true]);
        Office::query()->create(['agency_id' => $this->agency->id, 'name' => 'North']);
        $this->actingAs($this->principal)->put('http://localhost/agency/billing/plan', ['plan' => 'starter', 'interval' => 'month'])->assertSessionHasErrors('plan');
        $this->assertSame('network', $this->subscription()->plan->slug);
    }

    public function test_changing_plan_during_a_card_free_trial_needs_no_stripe(): void
    {
        Http::fake();
        $this->actingAs($this->principal)->put('http://localhost/agency/billing/plan', ['plan' => 'starter', 'interval' => 'month'])->assertSessionHasNoErrors();
        $this->assertSame('starter', $this->subscription()->plan->slug);
        Http::assertNothingSent();
    }

    public function test_cancel_at_period_end_and_resume(): void
    {
        $this->fakeStripe();
        $this->subscription()->forceFill(['stripe_subscription_id' => 'sub_1', 'stripe_item_id' => 'si_1', 'status' => SubscriptionStatus::Active])->save();

        $this->actingAs($this->principal)->post('http://localhost/agency/billing/cancel')->assertRedirect();
        $this->assertTrue($this->subscription()->cancel_at_period_end);
        Http::assertSent(fn (HttpRequest $r) => $r['cancel_at_period_end'] === 'true');

        $this->actingAs($this->principal)->post('http://localhost/agency/billing/resume')->assertRedirect();
        $this->assertFalse($this->subscription()->cancel_at_period_end);
    }

    public function test_paid_subscription_invoices_get_a_soldly_tax_invoice_once(): void
    {
        $this->agency->forceFill(['stripe_customer_id' => 'cus_1'])->save();
        $invoice = ['id' => 'in_1', 'customer' => 'cus_1', 'amount_paid' => 22900, 'subtotal' => 22900, 'payment_intent' => 'pi_9', 'lines' => ['data' => [['description' => '1 × SoldSolo Pro (at $229.00 / month)', 'amount' => 22900]]]];

        $this->webhook('invoice.paid', $invoice)->assertOk();
        $this->webhook('invoice.paid', $invoice, 'evt_2')->assertOk();
        $this->webhook('invoice.paid', ['id' => 'in_0', 'customer' => 'cus_1', 'amount_paid' => 0], 'evt_3')->assertOk(); // trial invoice

        $order = Order::query()->sole();
        $this->assertSame(OrderKind::Subscription, $order->kind);
        $this->assertSame($this->agency->id, $order->agency_id);
        $doc = Invoice::query()->sole();
        $this->assertSame(InvoiceType::TaxInvoice, $doc->type);
        $this->assertSame('soldly', $doc->issuer_key);
        $this->assertSame('SoldSolo Pty Ltd', $doc->issuer_name);
        $this->assertSame('Harbour Realty Pty Ltd', $doc->buyer_name);
        $this->assertSame('51 824 753 556', $doc->buyer_abn);
        $this->assertSame(2082, $doc->gst_cents);

        $this->actingAs($this->principal)->get('/invoices/'.$doc->public_id.'/pdf')->assertOk();
        $this->actingAs($this->principal)->get('http://localhost/agency/billing')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/billing')
            ->has('invoices', 1)
            ->where('subscription.plan', 'pro')
            ->where('subscription.status', 'trialing'));
    }

    public function test_failed_payments_start_fourteen_days_of_grace_then_pause(): void
    {
        $this->agency->forceFill(['stripe_customer_id' => 'cus_1'])->save();
        $this->subscription()->forceFill(['stripe_subscription_id' => 'sub_1', 'status' => SubscriptionStatus::Active])->save();

        $this->webhook('invoice.payment_failed', ['id' => 'in_1', 'customer' => 'cus_1'])->assertOk();
        $this->webhook('invoice.payment_failed', ['id' => 'in_1', 'customer' => 'cus_1'], 'evt_2')->assertOk(); // Stripe retry

        $s = $this->subscription();
        $this->assertSame(SubscriptionStatus::PastDue, $s->status);
        $this->assertEqualsWithDelta(now()->addDays(14)->getTimestamp(), $s->grace_ends_at?->getTimestamp(), 5);
        Notification::assertSentToTimes($this->principal, PaymentFailed::class, 1);
        $this->assertTrue($this->agency->refresh()->canStartNewListings());

        $this->travel(13)->days();
        $this->artisan('soldly:subscriptions:enforce')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::PastDue, $this->subscription()->status);

        $this->travel(2)->days();
        $this->artisan('soldly:subscriptions:enforce')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Paused, $this->subscription()->status);
        Notification::assertSentTo($this->principal, SubscriptionPaused::class, fn (SubscriptionPaused $n) => ! $n->afterTrial);
        $this->assertFalse($this->agency->refresh()->canStartNewListings());
    }

    public function test_trials_that_end_without_a_card_are_paused_or_cancelled(): void
    {
        $this->travel(15)->days();
        $this->artisan('soldly:subscriptions:enforce')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Paused, $this->subscription()->status);
        Notification::assertSentTo($this->principal, SubscriptionPaused::class, fn (SubscriptionPaused $n) => $n->afterTrial);

        $this->actingAs($this->principal)->get('http://localhost/agency')->assertInertia(fn (AssertableInertia $page) => $page->where('notice.tone', 'red'));

        $other = Agency::factory()->create();
        app(AgencyBilling::class)->startTrial($other, $this->plan('starter'), BillingInterval::Month)->forceFill(['cancel_at_period_end' => true])->save();
        $this->travel(15)->days();
        $this->artisan('soldly:subscriptions:enforce')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Cancelled, $other->subscription()->sole()->status);
    }

    public function test_trial_reminders_go_at_seven_three_and_one_days_once_each(): void
    {
        $this->travelTo(now()->addDays(6)->addSecond()); // 8 days left
        $this->artisan('soldly:trials:remind');
        Notification::assertNothingSent();

        $this->travel(1)->days(); // 7 left
        $this->artisan('soldly:trials:remind');
        $this->artisan('soldly:trials:remind');
        Notification::assertSentToTimes($this->principal, TrialEndingSoon::class, 1);

        $this->travel(4)->days(); // 3 left
        $this->artisan('soldly:trials:remind');
        $this->travel(2)->days(); // 1 left
        $this->artisan('soldly:trials:remind');
        Notification::assertSentToTimes($this->principal, TrialEndingSoon::class, 3);
        Notification::assertSentTo($this->principal, TrialEndingSoon::class, fn (TrialEndingSoon $n) => $n->daysLeft === 1);
        $this->assertSame([1, 3, 7], collect($this->subscription()->trial_reminders_sent)->sort()->values()->all());
    }

    public function test_only_principals_see_billing(): void
    {
        $admin = User::factory()->memberOf($this->agency, AgencyRole::Admin)->create();
        $this->actingAs($admin)->get('http://localhost/agency/billing')->assertForbidden();
        $this->actingAs($admin)->post('http://localhost/agency/billing/cancel')->assertForbidden();
    }

    public function test_the_billing_portal_opens_for_the_agency_customer(): void
    {
        $this->fakeStripe();
        $this->actingAs($this->principal)->withHeader('X-Inertia', 'true')->post('http://localhost/agency/billing/portal')
            ->assertHeader('X-Inertia-Location', 'https://billing.stripe.com/p/session_1');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/billing_portal/sessions') && $r['customer'] === 'cus_1');
    }

    public function test_plan_prices_changed_by_the_admin_get_new_stripe_prices(): void
    {
        $this->fakeStripe();
        $sync = app(StripePlanSync::class);
        $pro = $this->plan('pro');
        $first = $sync->price($pro, BillingInterval::Month);
        $this->assertSame($first, $sync->price($pro->refresh(), BillingInterval::Month));

        $pro->update(['monthly_price_cents' => 24900]);
        $second = $sync->price($pro->refresh(), BillingInterval::Month);

        $this->assertNotSame($first, $second);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/prices/'.$first) && $r['active'] === 'false');
        $this->assertSame([$pro->id, BillingInterval::Month], [$sync->fromPrice($second)[0]->id, $sync->fromPrice($second)[1]]);
    }

    public function test_paid_checkout_errors_are_reported_without_a_subscription(): void
    {
        $bare = Agency::factory()->create();
        $this->expectException(ValidationException::class);
        app(AgencyBilling::class)->checkout($bare, 'https://x.test', 'https://x.test');
    }
}
