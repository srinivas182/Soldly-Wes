<?php

namespace Tests\Feature;

use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\HqLeadCopies;
use App\Domain\Seller\Notifications\PrivateListingLeadCopy;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 70.8 (owner, 30 Dec 2026): Homes for sale on the main site, HQ copies of private listing leads, Live listings. */
class HomesForSaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.hq_private_sales' => true, 'soldly.domains.house' => 'homes.soldly.test']);
        Storefront::query()->create(['is_house' => true, 'name' => 'Soldly Homes', 'slug' => 'home']);
    }

    private function enquiry(Listing $listing, string $name = 'Ann'): Enquiry
    {
        return Enquiry::query()->create(['listing_id' => $listing->id, 'agency_id' => $listing->agency_id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New,
            'name' => $name, 'email' => strtolower($name).'@example.test', 'message' => 'Still available?', 'received_at' => now()]);
    }

    public function test_homes_for_sale_shows_only_private_sellers_homes_and_links_to_their_pages(): void
    {
        $mine = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory(), 'status' => ListingStatus::Active, 'bedrooms' => 4, 'listed_at' => now()->subDays(2)]);
        Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory(), 'status' => ListingStatus::Draft]);
        Listing::factory()->create(['agency_id' => Agency::factory(), 'status' => ListingStatus::Active]); // an agency's home never shows

        $this->get('/homes-for-sale')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('platform/homes-for-sale')
            ->where('total', 1)
            ->where('homes.0.id', $mine->public_id)
            ->where('homes.0.is_new', true)
            ->where('homes.0.url', fn ($url) => str_starts_with((string) $url, 'http://homes.soldly.test/property/')));
        $this->get('/homes-for-sale?beds=5')->assertInertia(fn (AssertableInertia $p) => $p->where('total', 0));
        $this->get('/homes-for-sale?show=under-offer')->assertInertia(fn (AssertableInertia $p) => $p->where('total', 0));
    }

    public function test_the_menu_item_and_page_only_show_while_private_selling_is_open(): void
    {
        $this->get('/how-it-works')->assertInertia(fn (AssertableInertia $p) => $p->where('brand.sellersOpen', true));
        config(['soldly.hq_private_sales' => false]);
        $this->get('/homes-for-sale')->assertRedirect('/sell');
        $this->get('/how-it-works')->assertInertia(fn (AssertableInertia $p) => $p->where('brand.sellersOpen', false));
    }

    public function test_hq_gets_a_copy_of_every_lead_on_a_private_listing_only(): void
    {
        Notification::fake();
        config(['soldly.contact.support_email' => 'hq@soldly.test']);
        $private = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory(), 'status' => ListingStatus::Active]);
        $agency = Listing::factory()->create(['agency_id' => Agency::factory(), 'status' => ListingStatus::Active]);

        $this->enquiry($private);
        $this->enquiry($agency, 'Ben');
        Notification::assertSentTimes(PrivateListingLeadCopy::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, PrivateListingLeadCopy::class,
            fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'hq@soldly.test' && $n->listing->is($private));

        app(HqLeadCopies::class)->set(false, 'hq@soldly.test');
        $this->enquiry($private, 'Cara');
        Notification::assertSentTimes(PrivateListingLeadCopy::class, 1);
    }

    public function test_hq_sees_buyer_leads_per_listing_and_only_a_super_admin_changes_lead_copies(): void
    {
        Notification::fake();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => User::factory(), 'status' => ListingStatus::Active]);
        $this->enquiry($listing);
        $this->enquiry($listing, 'Ben')->forceFill(['first_replied_at' => now(), 'status' => EnquiryStatus::Replied])->save();

        $support = User::factory()->withTwoFactor()->create(['platform_role' => PlatformRole::Support]);
        $this->actingAs($support)->get('/admin/private-selling/live')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('admin/private-listings')
            ->where('listings.data.0.leads', 2)->where('listings.data.0.waiting', 1)->where('totals.leads', 2)->where('canChange', false));
        $this->actingAs($support)->put('/admin/private-selling/lead-copies', ['on' => false, 'email' => 'x@soldly.test'])->assertForbidden();

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/private-selling/lead-copies', ['on' => true, 'email' => 'leads@soldly.test'])->assertRedirect();
        $this->assertSame('leads@soldly.test', app(HqLeadCopies::class)->email());
        $this->actingAs($admin)->put('/admin/private-selling/lead-copies', ['on' => true, 'email' => 'not an email'])->assertSessionHasErrors('email');
    }
}
