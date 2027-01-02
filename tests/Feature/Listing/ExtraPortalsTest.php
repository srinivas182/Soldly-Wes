<?php

declare(strict_types=1);

namespace Tests\Feature\Listing;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Payments;
use App\Domain\Billing\PaymentsReport;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Live\SendLiveText;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingReview;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Seller\Portals\Notifications\ExtraPortalsToPay;
use App\Domain\Seller\Portals\PortalExtras;
use App\Domain\Seller\Portals\PortalPrice;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 71.3 (Wes's minutes, 31 Dec 2026): portals a private seller chooses, priced from HQ's table, paid after approval. */
class ExtraPortalsTest extends BillingTestCase
{
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SellerPackageSeeder::class, PortalSeeder::class]);
        Notification::fake();
        Queue::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Hannah Price']);
        config(['syndication.house_agency_id' => Agency::factory()->create()->id]); // HQ's portal account can publish
    }

    private function listing(): Listing
    {
        return Listing::factory()->complete()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Draft,
            'headline' => 'Light-filled family home near the beach', 'description' => str_repeat('A lovely home with three bedrooms and a big garden. ', 3),
            'price_display' => 'Offers over $1.2m', 'price_min' => 1200000, 'price_max' => 1300000, 'state' => 'QLD', 'postcode' => '4561',
        ]);
    }

    private function pay(Listing $listing): void
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->firstOrFail();
        $order = $this->order([[$package->name, $package->price_cents]], ['listing_id' => $listing->id, 'user_id' => $this->seller->id]);
        $order->items()->update(['seller_package_id' => $package->id]);
        app(Payments::class)->markPaid($order, 'pi_'.$listing->id, 'card');
    }

    private function state(Listing $listing, string $key): ?PortalListingStatus
    {
        $portal = Portal::query()->where('key', $key)->firstOrFail();

        return ListingPortalState::query()->where('listing_id', $listing->id)->where('portal_id', $portal->id)->first()?->status;
    }

    public function test_the_most_specific_price_wins_and_no_match_means_hq_quotes(): void
    {
        $extras = app(PortalExtras::class);
        $listing = $this->listing();
        PortalPrice::query()->create(['portal_key' => 'domain', 'amount_cents' => 30000]);
        PortalPrice::query()->create(['portal_key' => 'domain', 'postcode_from' => 4000, 'postcode_to' => 4999, 'amount_cents' => 25000]);
        PortalPrice::query()->create(['portal_key' => 'domain', 'postcode_from' => 4000, 'postcode_to' => 4999, 'price_from' => 1000000, 'amount_cents' => 40000]);
        PortalPrice::query()->create(['portal_key' => 'domain', 'postcode_from' => 2000, 'postcode_to' => 2999, 'amount_cents' => 50000]);

        $this->assertSame(40000, $extras->priceFor($listing, 'domain')); // postcode and price both match
        $listing->forceFill(['price_min' => 500000, 'price_max' => null])->save();
        $this->assertSame(25000, $extras->priceFor($listing, 'domain')); // only the postcode row matches
        $listing->forceFill(['postcode' => '3000'])->save();
        $this->assertSame(30000, $extras->priceFor($listing, 'domain')); // the all-of-Australia row
        $this->assertNull($extras->priceFor($listing, 'homely')); // no row: HQ sets it at approval

        $choices = $extras->choices($listing);
        $this->assertSame(['socialrealestate', 'rea'], array_column($choices['included'], 'key'));
        $this->assertSame(['domain', 'allhomes', 'homely', 'view'], array_column($choices['optional'], 'key'));
    }

    public function test_the_seller_chooses_hq_confirms_the_price_the_listing_goes_live_and_extras_wait_for_payment(): void
    {
        PortalPrice::query()->create(['portal_key' => 'domain', 'amount_cents' => 30000]);
        $listing = $this->listing();

        // In the Studio: the seller ticks Domain and Homely; unknown portals are ignored.
        $this->actingAs($this->seller)->putJson("/seller/listings/{$listing->public_id}/extra-portals", ['portals' => ['domain', 'homely', 'made-up']])->assertOk()
            ->assertJsonPath('portal_extras.total_cents', 30000)
            ->assertJsonPath('portal_extras.to_quote', true);
        $this->actingAs($this->seller)->get("/seller/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listing.portal_extras.included.1.name', 'realestate.com.au')
            ->where('listing.portal_extras.optional.0.chosen', true));

        $this->pay($listing);
        $review = ListingReview::query()->sole();
        $this->assertSame([['key' => 'domain', 'name' => 'Domain', 'quoted_cents' => 30000], ['key' => 'homely', 'name' => 'Homely', 'quoted_cents' => null]], $review->extra_portals);

        // HQ must price Homely before approving: nothing changes until it does.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/approvals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pending.0.listing.private_portals.included', ['socialrealestate', 'rea'])
            ->where('pending.0.listing.private_portals.extras.1.key', 'homely'));
        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve", ['extra_prices' => ['domain' => null, 'homely' => null]])
            ->assertSessionHasErrors('extra_prices.homely');
        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);

        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve", ['extra_prices' => ['domain' => null, 'homely' => 15000]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(ListingStatus::Active, $listing->refresh()->status);
        Queue::assertPushed(SendLiveText::class, fn (SendLiveText $job) => $job->listingId === $listing->id); // Sprint 71.4
        $this->assertSame(PortalListingStatus::Queued, $this->state($listing, 'rea'));
        $this->assertSame(PortalListingStatus::OnHold, $this->state($listing, 'domain'));
        $this->assertSame(PortalListingStatus::OnHold, $this->state($listing, 'homely'));
        $this->assertNull($this->state($listing, 'allhomes')); // not chosen, not sent

        $order = Order::query()->where('kind', OrderKind::ExtraPortals)->sole();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(49500, $order->total_cents); // $300 + $150, plus 10% GST
        $this->assertSame($order->id, $review->refresh()->extra_portals_order_id);
        Notification::assertSentTo($this->seller, ExtraPortalsToPay::class);
        // QA, 2 Jan 2027: the payment shows on My sale too, with the portals by name.
        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.portals_due.order', $order->public_id)
            ->where('listings.0.portals_due.total_cents', 49500)
            ->where('listings.0.portals_due.portals', ['Domain', 'Homely']));

        // The seller sees what to pay; paying sends the extras.
        $this->actingAs($this->seller)->get("/seller/orders/{$order->public_id}")->assertInertia(fn (AssertableInertia $page) => $page->where('order.kind', 'extra_portals'));
        app(Payments::class)->markPaid($order, 'pi_extra', 'card');
        $this->assertSame(PortalListingStatus::Queued, $this->state($listing, 'domain'));
        $this->assertSame(PortalListingStatus::Queued, $this->state($listing, 'homely'));
        $this->assertSame(['Domain', 'Homely'], app(PortalExtras::class)->pending($listing)['portals'] ?? null);

        // HQ's payments report names the order.
        $rows = app(PaymentsReport::class)->rows(now('Australia/Sydney')->format('Y-m'));
        $this->assertContains('Extra portals', array_column($rows, 'for'));
    }

    public function test_without_extras_a_private_listing_goes_only_to_the_included_portals(): void
    {
        $listing = $this->listing();
        $this->pay($listing);
        $review = ListingReview::query()->sole();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post("/admin/approvals/{$review->id}/approve")->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(PortalListingStatus::Queued, $this->state($listing, 'rea'));
        $this->assertNull($this->state($listing, 'domain'));
        $this->assertSame(0, Order::query()->where('kind', OrderKind::ExtraPortals)->count());
    }

    public function test_hq_keeps_the_price_table_and_only_super_admins_change_it(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/private-selling/portals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('priceable.0.key', 'domain')
            ->has('packages'));
        $this->actingAs($admin)->put('/admin/private-selling/portal-prices', ['rows' => [
            ['portal_key' => 'domain', 'postcode_from' => 4000, 'postcode_to' => 4999, 'amount_cents' => 25000],
            ['portal_key' => 'homely', 'amount_cents' => 9900, 'note' => 'All of Australia'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, PortalPrice::query()->count());

        $this->actingAs($admin)->put('/admin/private-selling/portal-prices', ['rows' => [['portal_key' => 'rea', 'amount_cents' => 100]]])
            ->assertSessionHasErrors('rows.0.portal_key'); // included portals are never priced
        $this->actingAs($admin)->put('/admin/private-selling/portal-prices', ['rows' => [['portal_key' => 'domain', 'postcode_from' => 4999, 'postcode_to' => 4000, 'amount_cents' => 100]]])
            ->assertSessionHasErrors('rows.0.postcode_to');
        $this->assertSame(2, PortalPrice::query()->count());
    }
}
