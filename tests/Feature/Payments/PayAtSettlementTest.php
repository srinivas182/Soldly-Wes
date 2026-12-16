<?php

namespace Tests\Feature\Payments;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\PayLater\PayLater;
use App\Domain\Billing\PayLater\PayLaterNotice;
use App\Domain\Billing\PayLater\PayLaterPartner;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 48.3: pay at settlement through Property.Credit or CampaignAgent; the vendor chooses. */
class PayAtSettlementTest extends BillingTestCase
{
    private User $seller;

    private Listing $listing;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Kate Seller', 'email' => 'kate@example.com']);
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active]);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    private function connect(array $over = []): void
    {
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/pay-later/partners/property_credit', [...['enabled' => true, 'integration_key' => 'pc-key-1', 'application_url' => 'https://apply.property.credit/soldly',
                'fee_note' => 'A few straightforward fees, no interest.', 'notify_email' => 'partners@property.credit'], ...$over])->assertSessionHasNoErrors();
    }

    public function test_hq_connects_a_partner_and_the_seller_chooses_it_at_checkout(): void
    {
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/package")->assertInertia(fn (AssertableInertia $p) => $p->where('payLater', []));
        $this->connect();
        $partner = PayLaterPartner::query()->sole();
        $this->assertSame('pc-key-1', $partner->integration_key);
        $this->assertNotSame('pc-key-1', DB::table('pay_later_partners')->value('integration_key')); // kept encrypted
        $this->connect(['integration_key' => '']);
        $this->assertSame('pc-key-1', $partner->refresh()->integration_key); // empty keeps the saved key

        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/package")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('payLater.0.name', 'Property.Credit')->where('payLater.0.fee', 'A few straightforward fees, no interest.'));
        $response = $this->withHeader('X-Inertia', 'true')->post("/seller/listings/{$this->listing->public_id}/checkout", ['package' => 'plus', 'pay_with' => 'property_credit']);
        $location = (string) $response->headers->get('X-Inertia-Location');
        $this->flushHeaders();
        $order = Order::query()->sole();
        $this->assertStringStartsWith('https://apply.property.credit/soldly?reference='.$order->public_id, $location);
        $this->assertStringContainsString('email=kate%40example.com', $location);
        $this->assertSame([OrderStatus::Pending, 'property_credit', 'awaiting'], [$order->status, $order->pay_later_partner, $order->pay_later_status]);
        Notification::assertSentTo(new AnonymousNotifiable, PayLaterNotice::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'partners@property.credit');
        $this->get('/seller/orders/'.$order->public_id)->assertInertia(fn (AssertableInertia $p) => $p->where('order.pay_later.status', 'awaiting'));

        // HQ confirms the approval with the partner's reference: paid by the partner.
        $this->actingAs($this->admin)->post("/admin/pay-later/orders/{$order->public_id}/approve", ['reference' => ''])->assertSessionHasErrors('reference');
        $this->post("/admin/pay-later/orders/{$order->public_id}/approve", ['reference' => 'PC-7781'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame([OrderStatus::Paid, 'approved', 'PC-7781', 'property_credit'], [$order->status, $order->pay_later_status, $order->pay_later_reference, $order->payment_method]);
        $this->assertSame('plus', $this->listing->refresh()->package?->slug);
        $this->post("/admin/pay-later/orders/{$order->public_id}/approve", ['reference' => 'again'])->assertSessionHasErrors('order');

        // When the home sells, the partner is told once, so repayment happens at settlement.
        $this->assertSame(0, app(PayLater::class)->listingClosed($this->listing));
        $this->listing->forceFill(['status' => ListingStatus::Sold])->save();
        app(PayLater::class)->listingClosed($this->listing); // the outbox consumer may already have told them
        $this->assertNotNull($order->refresh()->pay_later_notified_at); // told once, by the outbox consumer or this call
        $this->assertSame(0, app(PayLater::class)->listingClosed($this->listing)); // never twice
        Notification::assertSentTo(new AnonymousNotifiable, PayLaterNotice::class, fn (PayLaterNotice $n) => str_contains($n->subject, 'has sold') && str_contains($n->subject, 'PC-7781'));
    }

    public function test_a_declined_application_leaves_card_payment_open_and_unknown_partners_are_refused(): void
    {
        $this->connect();
        $this->actingAs($this->seller)->post("/seller/listings/{$this->listing->public_id}/checkout", ['package' => 'plus', 'pay_with' => 'campaignagent'])->assertSessionHasErrors('pay_with');
        $this->withHeader('X-Inertia', 'true')->post("/seller/listings/{$this->listing->public_id}/checkout", ['package' => 'plus', 'pay_with' => 'property_credit']);
        $this->flushHeaders();
        $order = Order::query()->where('pay_later_status', 'awaiting')->sole();
        $this->actingAs($this->admin)->post("/admin/pay-later/orders/{$order->public_id}/decline")->assertSessionHasNoErrors();
        $this->assertSame(['declined', OrderStatus::Pending, null], [$order->refresh()->pay_later_status, $order->status, $order->payment_method]);
        $this->actingAs($this->seller)->get('/seller/orders/'.$order->public_id)->assertInertia(fn (AssertableInertia $p) => $p->where('order.pay_later.status', 'declined'));
    }

    public function test_each_agency_connects_its_own_partner_for_its_storefront(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $this->actingAs($principal)->put('/agency/payments/pay-later/partners/campaignagent', ['enabled' => true, 'integration_key' => 'X-ABCDEF',
            'application_url' => 'https://campaignagent.com.au/apply/harbour', 'fee_note' => 'Flat 6.9% fee, no interest.', 'notify_email' => 'agency@campaignagent.test'])->assertSessionHasNoErrors();
        $this->assertSame($agency->id, PayLaterPartner::query()->sole()->agency_id);
        $this->get('/agency/payments/pay-later')->assertInertia(fn (AssertableInertia $p) => $p->component('pay-later')->where('partners.0.enabled', false)->where('partners.1.enabled', true)->where('partners.1.has_key', true));
        $this->actingAs($agent)->get('/agency/payments/pay-later')->assertForbidden();
        // Soldly's own checkout doesn't offer the agency's partner.
        $house = Storefront::query()->where('is_house', true)->sole();
        $this->assertCount(0, app(PayLater::class)->available($house));
        $this->actingAs($principal)->put('/agency/payments/pay-later/partners/campaignagent', ['enabled' => true, 'application_url' => 'http://not-secure.test', 'fee_note' => 'x', 'notify_email' => 'nope'])
            ->assertSessionHasErrors(['application_url', 'fee_note', 'notify_email']);
    }
}
