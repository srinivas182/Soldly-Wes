<?php

namespace Tests\Feature\Payments;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\Notifications\SrePaymentNeeded;
use App\Domain\Sre\SreOrder;
use App\Domain\Sre\SrePackages;
use App\Domain\Sre\SrePayment;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 48.2: SRE packages charged in SRE's name to the saved card, with a Pay now link otherwise. */
class SreBillingTest extends BillingTestCase
{
    private Agency $agency;

    private User $sam;

    private User $principal;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['sre.packages_driver' => 'stub']);
        $settings = app(Settings::class);
        foreach (['sre.stripe.account' => 'acct_sre', 'sre.stripe.charges_enabled' => true, 'sre.stripe.payouts_enabled' => true, 'sre.stripe.enabled' => true] as $k => $v) {
            $settings->set($k, $v);
        }
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'stripe_customer_id' => 'cus_agency']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->listing = Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active]);
    }

    public function test_the_agencys_saved_card_is_charged_in_sres_name_and_the_order_goes_to_sre(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers/cus_agency' => Http::response(['id' => 'cus_agency', 'invoice_settings' => ['default_payment_method' => 'pm_agency']]),
            'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_sre', 'status' => 'succeeded']),
            'api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded']),
        ]);
        $order = app(SrePackages::class)->order($this->listing, 'sre-flex', $this->sam);
        $this->assertSame('ordered', $order->status);
        $this->assertNotNull($order->external_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/payment_intents') && $r['customer'] === 'cus_agency' && $r['payment_method'] === 'pm_agency'
            && $r['on_behalf_of'] === 'acct_sre' && $r['transfer_data']['destination'] === 'acct_sre' && $r['amount'] === 19900 && $r['off_session'] === 'true');
        $payment = SrePayment::query()->sole();
        $this->assertSame(['package', 'agency', 'paid', 'pi_sre'], [$payment->kind, $payment->payer, $payment->status, $payment->stripe_payment_intent_id]);
        Notification::assertNothingSent();

        // HQ refunds it in full; the money comes back from SRE's account and the order is cancelled.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->post("/admin/sre-payments/{$payment->id}/refund", ['confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->post("/admin/sre-payments/{$payment->id}/refund", ['confirm' => 'REFUND'])->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/refunds') && $r['payment_intent'] === 'pi_sre' && $r['reverse_transfer'] === 'true');
        $this->assertSame(['refunded', 'cancelled'], [$payment->refresh()->status, $order->refresh()->status]);
    }

    public function test_no_card_means_a_pay_now_link_and_the_order_waits_until_paid(): void
    {
        $this->agency->forceFill(['sre_billing' => 'agent'])->save();
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_sam']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_sre', 'url' => 'https://checkout.stripe.com/c/pay/cs_sre']),
        ]);
        $this->actingAs($this->sam)->post("/agent/listings/{$this->listing->public_id}/sre-order", ['package' => 'sre-flex'])
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'Pay now link'));
        $order = SreOrder::query()->sole();
        $payment = SrePayment::query()->sole();
        $this->assertSame(['awaiting_payment', null, 'user', 'pending'], [$order->status, $order->external_id, $payment->payer, $payment->status]);
        Notification::assertSentTo($this->sam, SrePaymentNeeded::class);
        Notification::assertNotSentTo($this->principal, SrePaymentNeeded::class); // the agent pays

        // The same package can't be ordered twice while it waits.
        $this->post("/agent/listings/{$this->listing->public_id}/sre-order", ['package' => 'sre-flex'])->assertSessionHasErrors('package');

        auth()->logout();
        $this->get('/sre-payments/'.$payment->pay_token)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sre-pay')->where('status', 'pending')->where('amount_cents', 19900));
        $this->withHeader('X-Inertia', 'true')->post('/sre-payments/'.$payment->pay_token.'/pay')->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_sre');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && $r['customer'] === 'cus_sam' && $r['payment_intent_data']['on_behalf_of'] === 'acct_sre'
            && $r['payment_intent_data']['setup_future_usage'] === 'off_session');
        $this->flushHeaders();

        $this->webhook('checkout.session.completed', ['id' => 'cs_sre', 'mode' => 'payment', 'payment_status' => 'paid', 'payment_intent' => 'pi_paid', 'metadata' => ['sre_payment_id' => (string) $payment->id]])->assertOk();
        $this->assertSame('paid', $payment->refresh()->status);
        $this->assertSame('ordered', $order->refresh()->status);
        $this->assertNotNull($order->external_id);
        $this->get('/sre-payments/'.$payment->pay_token)->assertInertia(fn (AssertableInertia $p) => $p->where('status', 'paid'));
    }

    public function test_a_declined_card_is_tried_again_and_unpaid_orders_are_cancelled_after_seven_days(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers/cus_agency' => Http::response(['id' => 'cus_agency', 'invoice_settings' => ['default_payment_method' => 'pm_agency']]),
            'api.stripe.com/v1/payment_intents' => Http::response(['error' => ['message' => 'Your card was declined.', 'code' => 'card_declined']], 402),
        ]);
        app(SrePackages::class)->order($this->listing, 'sre-flex', $this->sam);
        $payment = SrePayment::query()->sole();
        $this->assertSame(['failed', 'Your card was declined.', 1], [$payment->status, $payment->last_error, $payment->attempts]);
        Notification::assertSentTo([$this->sam, $this->principal], SrePaymentNeeded::class);

        $this->travel(25)->hours();
        $this->artisan('soldly:sre:payments')->expectsOutputToContain('Retried 1, cancelled 0')->assertSuccessful();
        $this->assertSame(2, $payment->refresh()->attempts);

        $this->travel(7)->days();
        $this->artisan('soldly:sre:payments')->expectsOutputToContain('cancelled 1')->assertSuccessful();
        $this->assertSame('cancelled', $payment->refresh()->status);
        $this->assertSame('cancelled', SreOrder::query()->sole()->status);
    }

    public function test_while_off_sre_still_invoices_directly(): void
    {
        app(Settings::class)->set('sre.stripe.enabled', false);
        Http::fake();
        $order = app(SrePackages::class)->order($this->listing, 'sre-flex', $this->sam);
        $this->assertSame('ordered', $order->status);
        $this->assertSame(0, SrePayment::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_agency_chooses_whose_card_pays(): void
    {
        $this->actingAs($this->principal)->put('/agency/sre/billing', ['payer' => 'agent'])->assertSessionHasNoErrors();
        $this->assertSame('agent', $this->agency->refresh()->sre_billing);
        $this->put('/agency/sre/billing', ['payer' => 'someone'])->assertSessionHasErrors('payer');
    }
}
