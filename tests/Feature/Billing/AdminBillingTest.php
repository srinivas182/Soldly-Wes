<?php

namespace Tests\Feature\Billing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\BillingMetrics;
use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Payments;
use App\Domain\Billing\RefundPolicy;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

class AdminBillingTest extends BillingTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AgencyPlanSeeder::class);
        Notification::fake();
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function subscription(string $plan, SubscriptionStatus $status, BillingInterval $interval = BillingInterval::Month, array $attributes = []): AgencySubscription
    {
        return AgencySubscription::query()->create([
            'agency_id' => Agency::factory()->create()->id,
            'agency_plan_id' => AgencyPlan::query()->where('slug', $plan)->value('id'),
            'interval' => $interval,
            'status' => $status,
            'trial_ends_at' => now()->subDays(20),
            ...$attributes,
        ]);
    }

    public function test_mrr_trial_conversion_and_churn(): void
    {
        $this->subscription('pro', SubscriptionStatus::Active, attributes: ['converted_at' => now()->subDays(10), 'stripe_subscription_id' => 'sub_a']);                 // 229
        $this->subscription('network', SubscriptionStatus::Active, BillingInterval::Year, ['converted_at' => now()->subDays(5), 'stripe_subscription_id' => 'sub_b']);   // 3990/12 = 332.50
        $this->subscription('starter', SubscriptionStatus::PastDue, attributes: ['converted_at' => now()->subDays(40), 'stripe_subscription_id' => 'sub_c']);            // 149
        $this->subscription('starter', SubscriptionStatus::Trialing, attributes: ['trial_ends_at' => now()->addDays(5)]);
        $this->subscription('pro', SubscriptionStatus::Paused);                                                                                                          // trial ended, never paid
        $this->subscription('pro', SubscriptionStatus::Cancelled, attributes: ['converted_at' => now()->subDays(60), 'ended_at' => now()->subDays(3)]);                   // churned

        $m = app(BillingMetrics::class)->summary();

        $this->assertSame(22900 + 33250 + 14900, $m['mrr_cents']);
        $this->assertSame(3, $m['paying']);
        $this->assertSame(1, $m['trialing']);
        $this->assertSame(14900, $m['trial_mrr_cents']);
        $this->assertSame(5, $m['trials_ended']);
        $this->assertSame(0.8, $m['trial_conversion']); // 4 of 5 ended trials paid
        $this->assertSame(1, $m['churned']);
        $this->assertSame(0.25, $m['churn']);            // 1 of the 4 paying at the start

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/dashboard')
            ->where('billing.mrr_cents', 71050)
            ->where('billing.churn', 0.25));
    }

    public function test_subscriptions_webhooks_record_conversion_and_end(): void
    {
        $s = $this->subscription('pro', SubscriptionStatus::Trialing, attributes: ['trial_ends_at' => now()->addDay()]);
        $s->agency->forceFill(['stripe_customer_id' => 'cus_z'])->save();

        $this->webhook('customer.subscription.updated', ['id' => 'sub_z', 'customer' => 'cus_z', 'status' => 'active', 'items' => ['data' => []]])->assertOk();
        $this->assertNotNull($s->refresh()->converted_at);
        $this->webhook('customer.subscription.deleted', ['id' => 'sub_z', 'customer' => 'cus_z', 'status' => 'canceled', 'items' => ['data' => []]], 'evt_2')->assertOk();
        $this->assertNotNull($s->refresh()->ended_at);
    }

    public function test_billing_views_and_filters(): void
    {
        $this->subscription('pro', SubscriptionStatus::PastDue, attributes: ['grace_ends_at' => now()->addDays(5)]);
        $this->subscription('starter', SubscriptionStatus::Trialing);
        $paid = $this->order([['Plus package', 129500]]);
        app(Payments::class)->markPaid($paid, 'pi_1', 'card');
        $agencyOrder = $this->order([['Plus package', 99000]], ['stripe_account' => 'acct_x'], Agency::factory()->create());
        app(Payments::class)->markPaid($agencyOrder, 'pi_2', 'card');

        $this->actingAs($this->admin)->get('/admin/billing?view=subscriptions&filter=past_due')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/billing')
            ->where('rows.total', 1)
            ->where('rows.data.0.status', 'past_due'));

        $this->actingAs($this->admin)->get('/admin/billing?view=payments')->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 2));
        $this->actingAs($this->admin)->get('/admin/billing?view=payments&filter=agencies')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.total', 1)
            ->where('rows.data.0.refundable_cents', 0)->where('rows.data.0.to_agency', true)); // agencies refund their own sales; the page says so (BILL-02)
        $this->actingAs($this->admin)->get('/admin/billing?view=payments&q=KATE')->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 2));
        $this->actingAs($this->admin)->get('/admin/billing?view=payments&q=%25')->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 0)); // wildcards are literal

        $principal = User::factory()->memberOf(Agency::factory()->create(), AgencyRole::Principal)->create();
        $this->actingAs($principal)->get('/admin/billing')->assertForbidden();
    }

    public function test_refunds_follow_the_policy_unless_overridden(): void
    {
        Http::fake(['api.stripe.com/v1/refunds' => fn () => Http::response(['id' => 're_'.uniqid(), 'status' => 'succeeded'])]);
        $house = Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $listing = Listing::factory()->create(['agency_id' => null, 'status' => ListingStatus::PendingApproval]);
        $order = $this->order([['Plus package', 129500]], ['listing_id' => $listing->id, 'storefront_id' => $house->id]);
        app(Payments::class)->markPaid($order, 'pi_1', 'card');

        $this->assertTrue(app(RefundPolicy::class)->allows($order->refresh()));
        $this->actingAs($this->admin)->post("/admin/billing/orders/{$order->public_id}/refund", ['amount' => '2000', 'reason' => 'Too much'])->assertSessionHasErrors('amount');
        $this->actingAs($this->admin)->post("/admin/billing/orders/{$order->public_id}/refund", ['amount' => '100', 'reason' => 'Changed their mind'])->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::PartlyRefunded, $order->refresh()->status);
        Http::assertSent(fn (HttpRequest $r) => $r['amount'] === 10000 && ! $r->hasHeader('Stripe-Account'));
        $this->assertSame(1, Invoice::query()->where('type', InvoiceType::CreditNote)->count());

        // Once the listing is approved the default policy says no refund.
        $listing->forceFill(['status' => ListingStatus::Active])->saveQuietly();
        $this->assertFalse(app(RefundPolicy::class)->allows($order->refresh()));
        $this->actingAs($this->admin)->post("/admin/billing/orders/{$order->public_id}/refund", ['reason' => 'Goodwill'])->assertSessionHasErrors('override_policy');
        $this->actingAs($this->admin)->post("/admin/billing/orders/{$order->public_id}/refund", ['reason' => 'Goodwill', 'override_policy' => true])->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Refunded, $order->refresh()->status);

        $this->actingAs($this->admin)->get('/admin/billing?view=refunds')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.total', 2)
            ->where('rows.data.0.by', $this->admin->name));
    }

    public function test_agency_payments_cannot_be_refunded_by_soldly(): void
    {
        $order = $this->order([['Plus', 99000]], ['stripe_account' => 'acct_x'], Agency::factory()->create());
        app(Payments::class)->markPaid($order, 'pi_9', 'card');

        $this->actingAs($this->admin)->post("/admin/billing/orders/{$order->public_id}/refund", ['reason' => 'Please refund'])->assertSessionHasErrors('amount');
    }

    public function test_storefronts_choose_their_refund_policy(): void
    {
        $agency = Agency::factory()->create();
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $this->assertSame('Full refund if you change your mind before your listing is approved.', $storefront->refundPolicyText());

        $this->actingAs($principal)->put('/agency/packages/refund-policy', ['refund_policy' => 'none'])->assertSessionHasNoErrors();
        $this->actingAs($principal)->put('/agency/packages/refund-policy', ['refund_policy' => 'always'])->assertSessionHasErrors('refund_policy');
        $this->assertSame('none', $storefront->refresh()->refund_policy);

        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::Draft]);
        $order = $this->order([['Plus', 99000]], ['listing_id' => $listing->id, 'storefront_id' => $storefront->id, 'kind' => OrderKind::SellerPackage], $agency);
        app(Payments::class)->markPaid($order, 'pi_3', 'card');
        $this->assertFalse(app(RefundPolicy::class)->allows($order->refresh()));
    }
}
