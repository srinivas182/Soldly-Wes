<?php

namespace Tests\Feature\Seller;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\SuccessFees\Notifications\SuccessFeeDue;
use App\Domain\Seller\SuccessFees\SuccessFees;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 15C.4: a package's fee when the home sells. */
class SuccessFeeTest extends BillingTestCase
{
    private Agency $agency;

    private Storefront $storefront;

    private User $seller;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->agency = Agency::factory()->create(['private_selling_enabled' => true]);
        $this->agency->forceFill(['gst_registered' => true])->save();
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Geelong Sell', 'slug' => 'geelong']);
        $this->storefront->paymentAccount()->create(['stripe_account_id' => 'acct_geelong', 'status' => 'active', 'charges_enabled' => true]);
        $this->seller = User::factory()->create(['name' => 'Kate Seller']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    private function package(array $fee): SellerPackage
    {
        return SellerPackage::query()->create(['storefront_id' => $this->storefront->id, 'slug' => 'p'.uniqid(), 'name' => 'Helping Hand', 'summary' => 'x',
            'price_cents' => 195000, 'billing_note' => 'Until sold', 'features' => ['A'], ...$fee]);
    }

    private function soldListing(SellerPackage $package, ?int $soldPrice): Listing
    {
        return Listing::factory()->for($this->agency)->create(['seller_id' => $this->seller->id, 'status' => ListingStatus::Sold, 'sold_at' => now(),
            'sold_price' => $soldPrice, 'seller_package_id' => $package->id]);
    }

    public function test_the_fee_is_worked_out_and_described_for_sellers(): void
    {
        $fixed = $this->package(['success_fee_kind' => 'fixed', 'success_fee_cents' => 200000]);
        $pct = $this->package(['success_fee_kind' => 'percent', 'success_fee_percent' => 1.5, 'success_fee_cap_cents' => 1000000]);
        $this->assertSame('$2,000 success fee when your home sells', SuccessFees::describe($fixed));
        $this->assertSame('1.5% of the sale price when your home sells (up to $10,000)', SuccessFees::describe($pct));
        $this->assertContains('Plus $2,000 success fee when your home sells', $fixed->toPublicArray()['included']);
        $this->assertSame(900000, SuccessFees::amountCents($pct, 600000)); // 1.5% of $600,000 = $9,000
        $this->assertSame(1000000, SuccessFees::amountCents($pct, 900000)); // capped at $10,000
        $this->assertNull(SuccessFees::amountCents($pct, null)); // waits for the sale price
        $this->assertNull(SuccessFees::describe($this->package([])));
    }

    public function test_selling_raises_the_fee_once_payable_to_the_agency_and_the_seller_pays_it(): void
    {
        $listing = $this->soldListing($this->package(['success_fee_kind' => 'percent', 'success_fee_percent' => 1.5]), 600000);
        $fees = app(SuccessFees::class);
        $order = $fees->onSold($listing);
        $this->assertNotNull($order);
        $this->assertNull($fees->onSold($listing)); // once only
        $this->assertSame(OrderKind::SuccessFee, $order->kind);
        $this->assertSame(900000, $order->total_cents);
        $this->assertSame(81818, $order->gst_cents);
        $this->assertSame('acct_geelong', $order->stripe_account);
        Notification::assertSentTo($this->seller, SuccessFeeDue::class);

        $this->actingAs($this->seller)->get('/seller/orders/'.$order->public_id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('order.kind', 'success_fee')->where('order.status', 'pending'));
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_fee', 'url' => 'https://checkout.stripe.com/c/pay/cs_fee'])]);
        $this->post('/seller/orders/'.$order->public_id.'/pay')->assertRedirect('https://checkout.stripe.com/c/pay/cs_fee');
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Stripe-Account', 'acct_geelong') && $r['line_items'][0]['price_data']['unit_amount'] === 900000);
    }

    public function test_no_fee_without_a_sale_price_for_a_percentage_or_a_payments_account(): void
    {
        $pct = $this->package(['success_fee_kind' => 'percent', 'success_fee_percent' => 1.5]);
        $this->assertNull(app(SuccessFees::class)->onSold($this->soldListing($pct, null)));
        $this->storefront->paymentAccount()->update(['charges_enabled' => false, 'status' => 'restricted']);
        $this->assertNull(app(SuccessFees::class)->onSold($this->soldListing($this->package(['success_fee_kind' => 'fixed', 'success_fee_cents' => 100000]), 500000)));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_agency_sets_the_fee_sees_it_and_can_waive_it(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', ['name' => 'Success', 'summary' => 'Pay more when it sells', 'price' => '995', 'billing_note' => 'Until sold',
            'features' => ['Signboard'], 'success_fee_kind' => 'percent', 'success_fee_percent' => '1.25', 'success_fee_cap' => '12000'])->assertSessionHasNoErrors();
        $package = $this->storefront->ownPackages()->where('name', 'Success')->sole();
        $this->assertSame(1.25, $package->success_fee_percent);
        $this->assertSame(1200000, $package->success_fee_cap_cents);
        $this->post('/agency/packages', ['name' => 'Bad', 'summary' => 'x', 'price' => '1', 'billing_note' => 'x', 'features' => ['x'], 'success_fee_kind' => 'fixed'])
            ->assertSessionHasErrors('success_fee');

        $order = app(SuccessFees::class)->onSold($this->soldListing($package, 400000));
        $this->get('/agency/payments')->assertInertia(fn (AssertableInertia $page) => $page->where('successFees.0.total_cents', 500000)->where('successFees.0.status', 'pending'));
        $this->post("/agency/payments/success-fees/{$order->public_id}/waive")->assertRedirect();
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'success_fee.waived']);
        $this->post("/agency/payments/success-fees/{$order->public_id}/waive")->assertStatus(422);
    }

    public function test_sellers_must_agree_to_the_fee_at_checkout(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
        $package = $this->package(['slug' => 'with-fee', 'success_fee_kind' => 'fixed', 'success_fee_cents' => 150000]);
        $listing = Listing::factory()->for($this->agency)->create(['seller_id' => $this->seller->id]);
        $this->actingAs($this->seller)->post("/seller/listings/{$listing->public_id}/checkout", ['package' => $package->slug])
            ->assertSessionHasErrors(['success_fee_ok' => 'Tick to agree to the success fee: $1,500 success fee when your home sells.']);
        $this->post("/seller/listings/{$listing->public_id}/checkout", ['package' => $package->slug, 'success_fee_ok' => true])->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
    }
}
