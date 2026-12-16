<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.1: every home in one search on the main site. */
class MainSearchTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private Agency $harbour;

    private Agency $hidden;

    private Storefront $harbourFront;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->harbour = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->harbourFront = Storefront::query()->create(['agency_id' => $this->harbour->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        $this->hidden = Agency::factory()->create(['name' => 'Quiet Realty']);
        Storefront::query()->create(['agency_id' => $this->hidden->id, 'name' => 'Quiet', 'slug' => 'quiet', 'show_on_main_site' => false]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true,
            'headline' => 'Sunny home', 'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null,
            'show_price' => true, 'sale_method' => SaleMethod::PrivateTreaty, 'listed_at' => now(), ...$attributes,
        ]);
    }

    public function test_buy_shows_private_and_agency_homes_but_not_agencies_that_opted_out(): void
    {
        $private = $this->listing(['headline' => 'Private home']);
        $agency = $this->listing(['agency_id' => $this->harbour->id, 'headline' => 'Agency home']);
        $this->listing(['agency_id' => $this->hidden->id, 'headline' => 'Hidden home']);
        $this->listing(['status' => ListingStatus::Draft, 'headline' => 'Draft home']);

        $this->get(self::MAIN.'/buy')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/search')
            ->where('mode', 'buy')
            ->where('results.total', 2)
            ->where('results.data', fn ($cards) => collect($cards)->pluck('listed_by')->sort()->values()->all() === ['Harbour Realty', 'Private seller'])
        );

        $path = app(PublicListings::class)->path($agency);
        $this->get(self::MAIN.'/buy?seller=agency')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('results.total', 1)
            ->where('results.data.0.url', 'http://harbour.stores.soldly.test'.$path.'?from=main')
        );
        $this->get(self::MAIN.'/buy?seller=private')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('results.total', 1)
            ->where('results.data.0.id', $private->public_id)
        );
    }

    public function test_rent_and_sold_show_the_right_homes_and_filters_apply(): void
    {
        $this->listing(['agency_id' => $this->harbour->id, 'listing_type' => ListingType::Rental, 'rent_per_week' => 650, 'price_min' => null, 'price_max' => null, 'headline' => 'Rental']);
        $this->listing(['agency_id' => $this->harbour->id, 'status' => ListingStatus::Sold, 'sold_at' => now(), 'headline' => 'Sold one']);
        $this->listing(['suburb_name' => 'Bondi', 'postcode' => '2026', 'bedrooms' => 2]);

        $this->get(self::MAIN.'/rent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'rent')->where('results.total', 1));
        $this->get(self::MAIN.'/sold')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'sold')->where('results.total', 1));
        $this->get(self::MAIN.'/buy?suburb=bondi&beds=2')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1));
        $this->get(self::MAIN.'/buy?beds=3')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 0));
        // A picked suggestion matches its own suburb and postcode only (Sprint 29.4).
        $this->get(self::MAIN.'/buy?suburb='.urlencode('Bondi NSW 2026'))->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1));
        $this->get(self::MAIN.'/buy?suburb='.urlencode('Bondi NSW 2999'))->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 0));
        $this->get(self::MAIN.'/buy?suburb=2026')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1));
    }

    public function test_a_filtered_search_is_not_indexed(): void
    {
        $this->get(self::MAIN.'/buy')->assertOk()->assertSee('<link rel="canonical" href="http://localhost/buy"', false);
        $this->get(self::MAIN.'/buy?suburb=manly')->assertOk()->assertSee('noindex', false);
        $this->get(self::MAIN.'/buy?seller=nobody')->assertSessionHasErrors('seller');
    }

    public function test_main_site_search_is_only_on_the_main_site(): void
    {
        // Sprint 48.11: on a storefront it leads to the storefront's own search instead of a 404.
        $this->get('http://harbour.stores.soldly.test/buy')->assertRedirect('/properties');
    }

    public function test_an_enquiry_after_arriving_from_the_main_site_says_so(): void
    {
        $listing = $this->listing(['agency_id' => $this->harbour->id]);
        $path = app(PublicListings::class)->path($listing);
        $host = 'http://harbour.stores.soldly.test';

        $this->get($host.$path.'?from=main')->assertOk();
        $this->post($host.$path.'/enquiries', ['name' => 'Mia Lopez', 'email' => 'mia@example.com', 'message' => 'Is it still available?'])->assertRedirect();

        $enquiry = Enquiry::acrossAgencies()->where('listing_id', $listing->id)->sole();
        $this->assertSame(EnquirySource::SoldSolo, $enquiry->source);
        $this->assertSame('Main site search', $enquiry->source_detail);
    }

    public function test_an_enquiry_from_the_storefront_itself_stays_a_storefront_enquiry(): void
    {
        $listing = $this->listing(['agency_id' => $this->harbour->id]);
        $path = app(PublicListings::class)->path($listing);
        $host = 'http://harbour.stores.soldly.test';

        $this->get($host.$path)->assertOk();
        $this->post($host.$path.'/enquiries', ['name' => 'Mia Lopez', 'email' => 'mia@example.com'])->assertRedirect();

        $this->assertSame(EnquirySource::Storefront, Enquiry::acrossAgencies()->where('listing_id', $listing->id)->sole()->source);
    }

    public function test_an_agency_can_keep_its_listings_off_the_main_site(): void
    {
        $principal = User::factory()->create();
        $this->harbour->memberships()->create(['user_id' => $principal->id, 'role' => 'principal', 'status' => 'active', 'joined_at' => now()]);

        $this->actingAs($principal)->post(self::MAIN.'/agency/storefront', [
            'name' => 'Harbour Private Sale', 'primary_color' => '#1F5C4A', 'brochure_layout' => 'classic', 'show_on_main_site' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($this->harbourFront->fresh()?->show_on_main_site);
    }
}
