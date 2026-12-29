<?php

namespace Tests\Feature\Hq;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Billing\Models\Order;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\HqPrivateSelling;
use App\Domain\Seller\Notifications\BuyersWaiting;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 69.7: buyers waiting on private sellers, the automatic reminder, portal failures and private orders. */
class BuyerFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
    }

    private function support(): User
    {
        return User::factory()->withTwoFactor()->create(['platform_role' => PlatformRole::Support]);
    }

    private function enquiry(Listing $listing, int $hoursAgo, string $name = 'Buyer'): Enquiry
    {
        return Enquiry::query()->create(['listing_id' => $listing->id, 'agency_id' => $listing->agency_id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New,
            'name' => $name, 'email' => strtolower($name).'@example.test', 'message' => 'Still available?', 'received_at' => now()->subHours($hoursAgo)]);
    }

    public function test_sellers_get_one_email_for_buyers_waiting_a_day_and_never_twice(): void
    {
        Notification::fake();
        $kim = User::factory()->create(['name' => 'Kim Park']);
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $kim->id, 'status' => ListingStatus::Active]);
        $this->enquiry($listing, 30, 'Ann');
        $this->enquiry($listing, 26, 'Ben');
        $this->enquiry($listing, 5, 'Too New');
        $this->enquiry($listing, 24 * 10, 'Too Old'); // a backlog from before is never emailed
        $agencyListing = Listing::factory()->create(['agency_id' => Agency::factory(), 'seller_id' => User::factory()->create()->id]);
        $this->enquiry($agencyListing, 30, 'Agency Buyer'); // an agency's listing: not ours to chase

        $this->artisan('soldly:sellers:buyers-waiting')->expectsOutput('Reminded 1 sellers.')->assertSuccessful();
        Notification::assertSentToTimes($kim, BuyersWaiting::class, 1);
        Notification::assertSentTo($kim, BuyersWaiting::class, fn (BuyersWaiting $n) => array_column($n->buyers, 'name') === ['Ann', 'Ben']
            && $n->toMail($kim)->subject === '2 buyers are waiting for your reply');

        $this->artisan('soldly:sellers:buyers-waiting')->expectsOutput('Reminded 0 sellers.');
        Notification::assertSentToTimes($kim, BuyersWaiting::class, 1);
    }

    public function test_the_follow_up_page_lists_waiting_buyers_and_flags_the_ones_to_call(): void
    {
        Notification::fake();
        $kim = User::factory()->create(['name' => 'Kim Park', 'phone' => '0400 000 001']);
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $kim->id, 'status' => ListingStatus::Active]);
        $old = $this->enquiry($listing, 50, 'Ann');
        $this->enquiry($listing, 30, 'Ben');
        $replied = $this->enquiry($listing, 30, 'Replied');
        $replied->forceFill(['first_replied_at' => now()])->save();

        $this->actingAs($this->support())->get('/admin/private-selling/follow-up')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/buyer-follow-up')
            ->where('counts', ['waiting' => 2, 'call' => 1])
            ->where('enquiries.data.0.buyer', 'Ann')
            ->where('enquiries.data.0.call', true)
            ->where('enquiries.data.0.seller.phone', '0400 000 001')
            ->where('enquiries.data.1.call', false));
        $this->actingAs($this->support())->get('/admin/private-selling/follow-up?show=call')->assertInertia(fn (AssertableInertia $page) => $page->where('enquiries.total', 1));

        $this->actingAs($this->support())->post("/admin/private-selling/follow-up/{$old->id}/remind")->assertSessionHas('status');
        Notification::assertSentToTimes($kim, BuyersWaiting::class, 1);
        $this->assertNotNull($old->fresh()?->seller_reminded_at);

        $this->assertSame('1 buyer has waited over 48 hours: call the seller', app(HqPrivateSelling::class)->overview()['needs'][0]['label']);
        $this->actingAs($this->support())->post("/admin/private-selling/follow-up/{$replied->id}/remind")->assertNotFound();
    }

    public function test_portal_publishing_shows_rejected_private_listings_with_the_fix(): void
    {
        $kim = User::factory()->create(['name' => 'Kim Park']);
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $kim->id]);
        $portal = Portal::query()->create(['key' => 'test-rea', 'name' => 'realestate.com.au', 'method' => 'reaxml']);
        ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => $portal->id, 'status' => PortalListingStatus::Rejected, 'attempts' => 2,
            'problems' => [['key' => 'photos', 'message' => 'At least one photo is needed.', 'fix' => 'Add a photo.', 'blocks' => true]]]);
        $agencyListing = Listing::factory()->create(['agency_id' => Agency::factory()]);
        ListingPortalState::query()->create(['listing_id' => $agencyListing->id, 'portal_id' => $portal->id, 'status' => PortalListingStatus::Rejected]);

        $this->actingAs($this->support())->get('/admin/private-selling/portals')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/private-portal-failures')
            ->where('failures.total', 1)
            ->where('failures.data.0.portal', $portal->name)
            ->where('failures.data.0.problems.0.fix', 'Add a photo.')
            ->where('failures.data.0.seller.name', 'Kim Park'));
    }

    public function test_orders_and_refunds_shows_private_seller_payments_only(): void
    {
        $kim = User::factory()->create();
        Order::query()->create(['kind' => OrderKind::SellerPackage, 'user_id' => $kim->id, 'buyer_name' => 'Kim', 'buyer_email' => 'kim@example.test',
            'subtotal_cents' => 69500, 'gst_cents' => 6950, 'total_cents' => 76450, 'status' => OrderStatus::Paid, 'paid_at' => now()]);
        Order::query()->create(['kind' => OrderKind::Subscription, 'agency_id' => Agency::factory()->create()->id, 'buyer_name' => 'Agency', 'buyer_email' => 'a@example.test',
            'subtotal_cents' => 10000, 'gst_cents' => 1000, 'total_cents' => 11000, 'status' => OrderStatus::Paid, 'paid_at' => now()]);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/private-selling/orders')->assertRedirect('/admin/billing?view=payments&filter=private');
        $this->actingAs($admin)->get('/admin/billing?view=payments&filter=private')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 1)->where('rows.data.0.buyer', 'Kim'));
    }
}
