<?php

namespace Tests\Feature\Seller;

use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Paying sends only a finished listing to approval; an unfinished one stays a draft (Sprint 26.2, S-08). */
class SellerPaymentSubmitTest extends BillingTestCase
{
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        Http::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seller = User::factory()->create(['name' => 'Olivia Grant']);
    }

    /** @param array<string, mixed> $overrides */
    private function listing(array $overrides = []): Listing
    {
        return Listing::factory()->complete()->create(array_merge([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Draft,
            'headline' => 'Room to grow in Seaview', 'description' => str_repeat('A bright family home close to the beach and shops. ', 3),
            'street_number' => '14', 'street_name' => 'Gull Street', 'price_display' => 'Offers over $1,050,000', 'bedrooms' => 4,
        ], $overrides));
    }

    private function buy(Listing $listing): Order
    {
        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/checkout', ['package' => 'free'])->assertRedirect();

        return Order::query()->where('listing_id', $listing->id)->sole();
    }

    public function test_a_finished_listing_goes_to_approval_when_paid(): void
    {
        $listing = $this->listing();
        $this->actingAs($this->seller)->get('/seller/listings/'.$listing->public_id.'/package')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('listing.first', true));

        $order = $this->buy($listing);

        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);
        $this->actingAs($this->seller)->get('/seller/orders/'.$order->public_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/seller/order')
            ->where('order.listing_status', 'pending_approval')
            ->where('order.listing_missing', null));
    }

    public function test_an_unfinished_listing_stays_a_draft_the_seller_can_submit(): void
    {
        $listing = $this->listing(['headline' => null, 'street_name' => null]);

        $order = $this->buy($listing);

        $listing->refresh();
        $this->assertSame(ListingStatus::Draft, $listing->status);
        $this->assertNotNull($listing->seller_package_id);
        $this->actingAs($this->seller)->get('/seller/orders/'.$order->public_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('order.listing_status', 'draft')
            ->where('order.listing_missing', 'headline, street address'));
        $this->actingAs($this->seller)->get('/seller/listings/'.$listing->public_id.'/package')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('listing.first', false));

        // Once finished, the seller submits it themselves.
        $listing->forceFill(['headline' => 'Room to grow in Seaview', 'street_name' => 'Gull Street'])->save();
        $this->actingAs($this->seller)->post('/seller/listings/'.$listing->public_id.'/submit')->assertRedirect();
        $this->assertSame(ListingStatus::PendingApproval, $listing->refresh()->status);
    }
}
