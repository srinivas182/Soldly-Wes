<?php

namespace Tests\Feature\Seller;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\InvoiceType;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Promo\PromoCode;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\PackageTemplates;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

class SellerCheckoutTest extends BillingTestCase
{
    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id]);
    }

    private function fakeCheckout(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => fn () => Http::response(['id' => 'cs_'.uniqid(), 'url' => 'https://checkout.stripe.com/c/pay/cs_seller'])]);
    }

    private function pay(Order $order, string $pi = 'pi_1'): void
    {
        $this->webhook('checkout.session.completed', ['mode' => 'payment', 'payment_status' => 'paid', 'client_reference_id' => $order->public_id, 'payment_intent' => $pi], 'evt_'.$pi)->assertOk();
    }

    public function test_the_package_page_shows_the_storefronts_packages_and_add_ons(): void
    {
        $this->actingAs($this->seller)->get('/seller/listings/'.$this->listing->public_id.'/package')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('areas/seller/package')
                ->has('packages', 4)
                ->has('addons', 6) // with the contract bundle (Sprint 17.1) and the own number (Sprint 73.3)
                ->where('current', null)
                ->where('canPay', true));

        $other = User::factory()->create();
        Listing::factory()->create(['agency_id' => null, 'seller_id' => $other->id]);
        $this->actingAs($other)->get('/seller/listings/'.$this->listing->public_id.'/package')->assertNotFound();
    }

    public function test_a_seller_buys_a_package_with_add_ons_on_soldlys_stripe_account(): void
    {
        $this->fakeCheckout();

        $this->actingAs($this->seller)->withHeader('X-Inertia', 'true')
            ->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'plus', 'addons' => ['floor-plan', 'photography']])
            ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_seller');
        $this->flushHeaders();

        $order = Order::query()->sole();
        $this->assertSame(142450 + 16390 + 38390, $order->total_cents); // Soldly's prices plus 10% GST (Sprint 38.6)
        $this->assertNull($order->agency_id);
        $this->assertNull($order->stripe_account);
        $this->assertSame($this->listing->id, $order->listing_id);
        $this->assertCount(3, $order->items);
        Http::assertSent(fn (HttpRequest $r) => ! $r->hasHeader('Stripe-Account')
            && $r['payment_method_types'] === ['card'] // Afterpay is off until Stripe approves it
            && str_ends_with($r['success_url'], '/seller/orders/'.$order->public_id)
            && count($r['line_items']) === 3);

        $this->pay($order);

        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->listing->refresh();
        $this->assertSame('plus', $this->listing->package?->slug);
        $this->assertNotNull($this->listing->package_paid_at);
        $invoice = Invoice::query()->sole();
        $this->assertSame(InvoiceType::TaxInvoice, $invoice->type);
        $this->assertSame('soldly', $invoice->issuer_key);

        $this->actingAs($this->seller)->get('/seller/orders/'.$order->public_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/seller/order')
            ->where('order.settled', true)
            ->where('invoice.number', $invoice->number));
        $this->actingAs($this->seller)->get('/seller/receipts')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/seller/receipts')
            ->has('orders', 1)
            ->where('orders.0.documents.0.number', $invoice->number));
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page->where('listings.0.package', 'Plus'));
    }

    public function test_my_sale_shows_your_package_and_upgrades_at_the_difference_only(): void
    {
        // Minutes of 2 Jan 2027 (Sprint 75.2): choose and upgrade packages from the seller dashboard.
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.packages.current', null)
            ->where('listings.0.packages.options.0.upgrade', false)
            ->has('listings.0.packages.options.0.pay'));

        $this->fakeCheckout();
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'essentials']);
        $this->pay(Order::query()->sole());

        $this->actingAs($this->seller)->get('/seller')->assertInertia(function (AssertableInertia $page): void {
            $page->where('listings.0.packages.current.name', 'Essentials')
                ->where('listings.0.packages.options', function ($options): bool {
                    $plus = collect($options)->firstWhere('slug', 'plus');

                    return $plus !== null && $plus['upgrade'] === true && $plus['pay_cents'] === 142450 - 76450 && $plus['pay'] === '$660'
                        && collect($options)->doesntContain('slug', 'essentials');
                });
        });
    }

    public function test_upgrades_cost_the_difference_and_add_ons_are_bought_once(): void
    {
        $this->fakeCheckout();
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'essentials', 'addons' => ['signboard']]);
        $this->pay(Order::query()->sole());

        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'plus']);
        $upgrade = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(142450 - 76450, $upgrade->total_cents); // the difference, both with GST (Sprint 38.6)
        $this->assertSame('Upgrade from Essentials to Plus', $upgrade->items->sole()->description);

        // No downgrades, nothing twice.
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'free'])->assertSessionHasErrors('package');
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['addons' => ['signboard']])->assertSessionHasErrors('addons');
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', [])->assertSessionHasErrors('package');

        // An add-on on its own, later.
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['addons' => ['floor-plan']])->assertSessionHasNoErrors();
        $this->assertSame(16390, Order::query()->latest('id')->firstOrFail()->total_cents);
    }

    public function test_add_ons_need_a_package_first(): void
    {
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['addons' => ['floor-plan']])->assertSessionHasErrors('package');
    }

    public function test_the_free_package_never_asks_for_a_card(): void
    {
        Http::fake();
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'free'])
            ->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame(OrderStatus::Free, $order->status);
        $this->assertSame('free', $this->listing->refresh()->package?->slug);
        $this->assertSame(0, Invoice::query()->count());
        Http::assertNothingSent();
    }

    public function test_promo_codes_are_priced_before_paying_and_applied(): void
    {
        $this->fakeCheckout();
        PromoCode::query()->create(['storefront_id' => null, 'code' => 'HALF', 'kind' => 'percent', 'amount' => 5000, 'package_slugs' => ['plus']]);

        $this->actingAs($this->seller)->postJson('/seller/listings/'.$this->listing->public_id.'/quote', ['package' => 'plus', 'addons' => ['floor-plan'], 'promo_code' => 'half'])
            ->assertOk()
            ->assertJson(['code' => 'HALF', 'label' => '50% off', 'discount_cents' => 71225, 'total_cents' => 142450 + 16390 - 71225]);
        $this->assertSame(0, Order::query()->count()); // pricing saves nothing

        $this->actingAs($this->seller)->postJson('/seller/listings/'.$this->listing->public_id.'/quote', ['package' => 'essentials', 'promo_code' => 'HALF'])
            ->assertStatus(422)->assertJsonValidationErrors('promo_code');

        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'plus', 'promo_code' => 'HALF']);
        $order = Order::query()->sole();
        $this->assertSame(71225, $order->discount_cents);
        $this->pay($order);
        $this->assertSame(1, PromoCode::query()->sole()->uses);
    }

    public function test_agency_storefronts_take_no_package_orders(): void
    {
        $this->fakeCheckout();
        $agency = Agency::factory()->create(['legal_name' => 'Harbour Realty Pty Ltd', 'abn' => '51 824 753 556']);
        $agency->forceFill(['gst_registered' => true])->save();
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        app(PackageTemplates::class)->copyTo($storefront);
        $storefront->ownPackages()->where('slug', 'plus')->update(['price_cents' => 99000]);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'seller_id' => $this->seller->id]);

        // Sprint 69.4: private selling is run by Soldly alone, so an agency's storefront sells no packages,
        // even with payments connected.
        $storefront->paymentAccount()->create(['stripe_account_id' => 'acct_harbour', 'status' => 'active', 'charges_enabled' => true]);
        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/checkout', ['package' => 'plus'])
            ->assertSessionHasErrors(['package' => "Harbour Private Sale doesn't sell private-sale packages. Packages are sold by SoldSolo."]);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_afterpay_is_offered_only_when_switched_on_and_within_limits(): void
    {
        config(['soldly.payments.afterpay' => true]);
        $this->fakeCheckout();
        $this->actingAs($this->seller)->post('/seller/listings/'.$this->listing->public_id.'/checkout', ['package' => 'plus']);
        Http::assertSent(fn (HttpRequest $r) => $r['payment_method_types'] === ['card', 'afterpay_clearpay']);

        $other = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id]);
        $this->actingAs($this->seller)->post('/seller/listings/'.$other->public_id.'/checkout', ['package' => 'assisted']); // $2,995 is over Afterpay's limit
        Http::assertSent(fn (HttpRequest $r) => $r['payment_method_types'] === ['card'] && $r['line_items'][0]['price_data']['unit_amount'] === 329450); // $2,995 + GST
    }
}
