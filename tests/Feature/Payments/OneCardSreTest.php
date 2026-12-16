<?php

namespace Tests\Feature\Payments;

use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Credits\PackageCredits;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Sre\SrePayment;
use App\Domain\Sre\SreStripe;
use App\Domain\Sre\Statements\SreStatements;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 48.1: one card for Soldly and SRE; the SRE part goes to SRE's Stripe account with the charge. */
class OneCardSreTest extends BillingTestCase
{
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->update(['includes_sre' => true]);
        app(Settings::class)->set('sre.package_cost_cents', 19900);
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW', 'slug' => 'manly-nsw-2095']);
        $this->buyer = User::factory()->create(['name' => 'Kate Seller', 'email' => 'kate@example.com']);
    }

    private function sreReady(bool $on = true): void
    {
        $settings = app(Settings::class);
        $settings->set('sre.stripe.account', 'acct_sre');
        $settings->set('sre.stripe.charges_enabled', true);
        $settings->set('sre.stripe.payouts_enabled', true);
        $settings->set('sre.stripe.enabled', $on);
    }

    private function sreOrder(): Order
    {
        return app(PackageCredits::class)->buy($this->buyer, 'plus', ['street_address' => '10 Bay Street', 'place' => 'Manly NSW 2095']);
    }

    private function fake(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_kate']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
            'api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded']),
        ]);
    }

    public function test_while_off_nothing_changes(): void
    {
        $this->fake();
        $this->sreReady(false);
        $order = $this->sreOrder();
        app(Payments::class)->checkout($order, 'https://soldly.test/ok', 'https://soldly.test/no');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions') && ! isset($r['payment_intent_data']['transfer_data']) && isset($r['customer_email']) && ! isset($r['customer']));
        $this->assertSame(0, $order->refresh()->sre_transfer_cents);
        $this->assertFalse(app(SreStripe::class)->enabled());
    }

    public function test_one_payment_sends_the_sre_part_to_sre_and_saves_the_card(): void
    {
        $this->fake();
        $this->sreReady();
        $order = $this->sreOrder();
        app(Payments::class)->checkout($order, 'https://soldly.test/ok', 'https://soldly.test/no');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r['payment_intent_data']['transfer_data'] === ['destination' => 'acct_sre', 'amount' => 19900]
            && $r['payment_intent_data']['setup_future_usage'] === 'off_session'
            && $r['customer'] === 'cus_kate' && ! isset($r['customer_email'])
            && str_contains((string) $r['custom_text']['submit']['message'], 'remove it at any time'));
        $this->assertSame('cus_kate', $this->buyer->refresh()->stripe_customer_id);
        $this->assertSame(19900, $order->refresh()->sre_transfer_cents);

        $this->webhook('checkout.session.completed', ['mode' => 'payment', 'payment_status' => 'paid', 'client_reference_id' => $order->public_id, 'payment_intent' => 'pi_1'])->assertOk();
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $payment = SrePayment::query()->sole();
        $this->assertSame(['package_part', 'paid', 19900, 'pi_1'], [$payment->kind, $payment->status, $payment->amount_cents, $payment->stripe_payment_intent_id]);

        // The statement shows it as paid automatically, and it isn't owed again.
        $period = now('Australia/Sydney')->format('Y-m');
        $totals = app(SreStatements::class)->totals($period);
        $this->assertSame([0, 19900], [$totals['owed_cents'], $totals['auto_cents']]);
        $this->assertStringEndsWith('(paid automatically)', app(SreStatements::class)->lines($period)[0]['description']);

        // A full refund takes SRE's part back from SRE's account too.
        app(Payments::class)->refund($order, null, 'Changed their mind', null);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/refunds') && $r['reverse_transfer'] === 'true');
        $this->assertSame('refunded', $payment->refresh()->status);
    }

    public function test_hq_sets_up_sres_account_and_can_only_switch_on_when_it_is_ready(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        Http::fake([
            'api.stripe.com/v1/accounts' => Http::response(['id' => 'acct_sre']),
            'api.stripe.com/v1/account_links' => Http::response(['url' => 'https://connect.stripe.com/setup/e/acct_sre']),
            'api.stripe.com/v1/accounts/acct_sre' => Http::response(['id' => 'acct_sre', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true]),
        ]);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin/sre-payments')->assertOk();
        $this->put('/admin/sre-payments/switch', ['on' => true])->assertSessionHasErrors('on');
        $this->withHeader('X-Inertia', 'true')->post('/admin/sre-payments/onboarding')->assertHeader('X-Inertia-Location', 'https://connect.stripe.com/setup/e/acct_sre');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/accounts') && $r['type'] === 'express' && $r['capabilities']['transfers']['requested'] === true);
        $this->flushHeaders();
        $this->get('/admin/sre-payments/return')->assertRedirect('/admin/sre-payments');
        $this->assertTrue(app(SreStripe::class)->ready());
        $this->put('/admin/sre-payments/switch', ['on' => true])->assertSessionHasNoErrors();
        $this->assertTrue(app(SreStripe::class)->enabled());
        $this->actingAs(User::factory()->create())->get('/admin/sre-payments')->assertForbidden();
    }

    public function test_people_remove_their_saved_card(): void
    {
        $this->buyer->forceFill(['stripe_customer_id' => 'cus_kate'])->save();
        Http::fake([
            'api.stripe.com/v1/payment_methods*' => Http::response(['data' => [['id' => 'pm_1']]]),
            'api.stripe.com/v1/payment_methods/pm_1/detach' => Http::response(['id' => 'pm_1']),
        ]);
        $this->actingAs($this->buyer)->get('/settings/profile')->assertInertia(fn ($p) => $p->where('hasSavedCard', true));
        $this->delete('/settings/saved-card')->assertSessionHas('status', 'Your saved card has been removed.');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/pm_1/detach'));
    }
}
