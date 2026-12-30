<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PublicListingTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    private const AGENCY = 'http://harbour.stores.soldly.test';

    private User $seller;

    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storage::fake('local');
        Notification::fake();
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->agency = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        $this->seller = User::factory()->create(['phone' => '0412 345 678']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => null, 'seller_id' => $this->seller->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true,
            'headline' => 'Sunny home near the beach', 'description' => "First paragraph.\n\nSecond paragraph.",
            'bedrooms' => 3, 'bathrooms' => 2, 'car_spaces' => 1, 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, 'show_price' => true,
            'sale_method' => SaleMethod::PrivateTreaty, 'features' => ['dishwasher'], 'listed_at' => now(), ...$attributes,
        ]);
    }

    private function photo(Listing $listing): ListingMedia
    {
        $store = app(MediaStore::class);
        $paths = [];
        foreach (['original', 'large', 'medium', 'thumb'] as $size) {
            $paths[$size] = "listings/{$listing->public_id}/x/{$size}.jpg";
            $store->put($paths[$size], "jpeg-{$size}", 'image/jpeg');
        }

        return ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => $paths['original'], 'variant_paths' => $paths, 'position' => 1, 'is_hero' => true, 'room' => 'exterior', 'checks' => []]);
    }

    public function test_a_live_listing_has_a_public_page_with_structured_data(): void
    {
        $listing = $this->listing();
        $photo = $this->photo($listing);
        $path = app(PublicListings::class)->path($listing);

        $this->assertSame('/property/manly-nsw-2095-'.strtolower($listing->public_id), $path);
        $response = $this->get(self::HOUSE.$path)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/property')
            ->where('listing.address', '12 Harbour St, Manly NSW 2095')
            ->where('listing.price', '$1,500,000')
            ->where('listing.features.0.label', 'Dishwasher')
            ->where('listing.photos.0.src', "/listing-photos/{$listing->public_id}/{$photo->id}/large.jpg")
            ->where('listing.photos.0.alt', 'Front of the property, 12 Harbour St, Manly NSW 2095')
            ->where('listing.can_enquire', true)
            ->where('listing.seller_phone', null));

        $html = (string) $response->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.self::HOUSE.$path.'">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.self::HOUSE."/listing-photos/{$listing->public_id}/{$photo->id}/large.jpg\">", $html);
        $this->assertStringContainsString('"@type":"RealEstateListing"', $html);
        $this->assertStringContainsString('"price":1500000', $html);
        $this->assertStringNotContainsString('0412', $html);

        // Photos are served at stable addresses while the listing is public.
        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$photo->id}/large.jpg")->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'max-age=86400, public');
        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$photo->id}/original.jpg")->assertNotFound();
    }

    /** Sprint 67.1 (Wes): the agent price guide PDF opens from beside the price and can be downloaded. Other documents stay private. */
    public function test_the_agent_price_guide_is_public_and_opens_or_downloads(): void
    {
        $listing = $this->listing();
        $this->photo($listing);
        $store = app(MediaStore::class);
        $store->put("listings/{$listing->public_id}/guide.pdf", "%PDF-1.4\nguide", 'application/pdf');
        $store->put("listings/{$listing->public_id}/s32.pdf", "%PDF-1.4\ns32", 'application/pdf');
        $guide = ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Document, 'doc_kind' => 'price_guide', 'visibility' => 'private',
            'path' => "listings/{$listing->public_id}/guide.pdf", 'mime_type' => 'application/pdf', 'position' => 1, 'checks' => []]);
        $other = ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Document, 'doc_kind' => 'disclosure', 'visibility' => 'on_request',
            'path' => "listings/{$listing->public_id}/s32.pdf", 'mime_type' => 'application/pdf', 'position' => 2, 'checks' => []]);
        $path = app(PublicListings::class)->path($listing);

        $this->get(self::HOUSE.$path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listing.price_guide_pdf.url', "/listing-photos/{$listing->public_id}/{$guide->id}/file.pdf")
            ->where('listing.price_guide_pdf.label', 'Agent price guide')
            ->where('listing.documents', ['Disclosure document']));

        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$guide->id}/file.pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="12-harbour-st-manly-nsw-2095-price-guide.pdf"');
        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$guide->id}/file.pdf?download=1")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="12-harbour-st-manly-nsw-2095-price-guide.pdf"');
        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$other->id}/file.pdf")->assertNotFound();
        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$guide->id}/large.jpg")->assertNotFound();

        Listing::query()->whereKey($listing->id)->update(['status' => ListingStatus::Draft->value]);
        $this->get(self::HOUSE."/listing-photos/{$listing->public_id}/{$guide->id}/file.pdf")->assertNotFound();
    }

    /** Sprint 68.1 (Wes): all photos and the floor plans open on their own full-size page; drafts have none. */
    public function test_all_photos_and_floor_plans_have_their_own_full_size_page(): void
    {
        $listing = $this->listing();
        $photo = $this->photo($listing);
        $store = app(MediaStore::class);
        $store->put("listings/{$listing->public_id}/plan.pdf", "%PDF-1.4\nplan", 'application/pdf');
        $plan = ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::FloorPlan, 'path' => "listings/{$listing->public_id}/plan.pdf",
            'mime_type' => 'application/pdf', 'position' => 2, 'checks' => []]);
        $path = app(PublicListings::class)->path($listing);

        $this->get(self::HOUSE.$path)->assertInertia(fn (AssertableInertia $page) => $page->where('listing.photos_url', $path.'/photos'));
        $response = $this->get(self::HOUSE.$path.'/photos')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/property-photos')
            ->where('address', '12 Harbour St, Manly NSW 2095')
            ->where('listingUrl', $path)
            ->where('photos.0.src', "/listing-photos/{$listing->public_id}/{$photo->id}/large.jpg")
            ->where('floorPlans.0.src', "/listing-photos/{$listing->public_id}/{$plan->id}/file.pdf")
            ->where('floorPlans.0.pdf', true));
        $html = (string) $response->getContent();
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);

        Listing::query()->whereKey($listing->id)->update(['status' => ListingStatus::Draft->value]);
        $this->get(self::HOUSE.$path.'/photos')->assertNotFound();
    }

    /** Sprint 68.1 (Wes): the agent can turn the repayments guide off; it is on by default. */
    public function test_the_repayments_guide_can_be_turned_off(): void
    {
        $listing = $this->listing();
        $path = app(PublicListings::class)->path($listing);
        $this->get(self::HOUSE.$path)->assertInertia(fn (AssertableInertia $page) => $page->where('listing.show_repayments', true));

        Listing::query()->whereKey($listing->id)->update(['show_repayments' => false]);
        $this->get(self::HOUSE.$path)->assertInertia(fn (AssertableInertia $page) => $page->where('listing.show_repayments', false));

        $keys = app(ListingSchema::class)->keys($listing->fresh());
        $this->assertContains('show_repayments', $keys);
    }

    /** Sprint 51.9: the map, the suburb at a glance, the repayments guide, calendar times and the agency logo. */
    public function test_the_page_has_the_map_the_suburb_at_a_glance_and_a_price_for_repayments(): void
    {
        $suburb = Suburb::factory()->create(['name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095']);
        SuburbMedian::query()->create(['suburb_id' => $suburb->id, 'property_type' => 'house', 'median_price' => 2100000, 'sales_count' => 40,
            'period_end' => now()->subMonth()->toDateString(), 'source' => 'NSW Valuer General']);
        $listing = $this->listing(['suburb_id' => $suburb->id, 'latitude' => -33.797, 'longitude' => 151.288, 'price_min' => 1500000, 'price_max' => 1600000]);
        foreach ([[10, 1400000, true], [20, 1500000, false], [30, null, false]] as $n => [$days, $price, $disclosed]) {
            $this->listing(['suburb_id' => $suburb->id, 'status' => ListingStatus::Sold, 'listed_at' => now()->subDays(40 + $days), 'sold_at' => now()->subDays(40 - $n),
                'sold_price' => $price, 'sold_price_disclosed' => $disclosed, 'street_name' => "Sold Street {$n}"]);
        }
        $at = now()->addDays(2)->setTime(10, 0);
        Inspection::query()->create(['listing_id' => $listing->id, 'type' => InspectionType::OpenHome, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30)]);

        $this->get(self::HOUSE.app(PublicListings::class)->path($listing))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listing.geo', ['lat' => -33.797, 'lng' => 151.288])
            ->where('listing.state', 'NSW')
            ->where('listing.price_guide', 1550000)
            ->where('listing.inspections.0.ends_at', $at->copy()->addMinutes(30)->toIso8601String())
            ->where('listing.snapshot.suburb', 'Manly')
            ->where('listing.snapshot.median.price', 2100000)
            ->where('listing.snapshot.median.source', 'NSW Valuer General')
            ->where('listing.snapshot.median_days', 21)
            ->has('listing.snapshot.sold', 3)
            ->where('listing.snapshot.sold.2.price', 1400000) // newest first
            ->where('listing.snapshot.sold.1.price', null)); // not disclosed, so not shown

        // A hidden address gives no map position.
        $hidden = $this->listing(['suburb_id' => $suburb->id, 'display_street_address' => false, 'latitude' => -33.79, 'longitude' => 151.28]);
        $this->get(self::HOUSE.app(PublicListings::class)->path($hidden))->assertInertia(fn (AssertableInertia $page) => $page->where('listing.geo', null));
    }

    public function test_hidden_addresses_never_appear_and_old_addresses_redirect(): void
    {
        $listing = $this->listing(['display_street_address' => false, 'latitude' => -33.79, 'longitude' => 151.28]);
        $path = app(PublicListings::class)->path($listing);

        $this->get(self::HOUSE.$path)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listing.address', 'Manly NSW 2095')
            ->where('listing.map', null));
        $this->assertStringNotContainsString('Harbour St', (string) $this->get(self::HOUSE.$path)->getContent());

        $this->get(self::HOUSE.'/property/old-suburb-nsw-2000-'.strtolower($listing->public_id))->assertRedirect($path)->assertStatus(301);
    }

    public function test_only_public_listings_on_their_own_storefront_are_shown(): void
    {
        $draft = $this->listing(['status' => ListingStatus::Draft]);
        $agencyListing = $this->listing(['agency_id' => $this->agency->id, 'seller_id' => null]);
        $withdrawn = $this->listing(['status' => ListingStatus::Withdrawn]);
        $pages = app(PublicListings::class);

        $this->get(self::HOUSE.$pages->path($draft))->assertNotFound();
        $this->get(self::HOUSE.$pages->path($agencyListing))->assertNotFound();
        $this->get(self::AGENCY.$pages->path($agencyListing))->assertOk();
        $this->get(self::HOUSE.$pages->path($withdrawn))->assertStatus(410)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/property-gone'))
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get(self::HOUSE.'/property/not-a-listing')->assertNotFound();
    }

    public function test_search_filters_and_sold_listings(): void
    {
        $this->listing(['bedrooms' => 2, 'price_min' => 800000]);
        $this->listing(['bedrooms' => 4, 'suburb_name' => 'Dee Why', 'postcode' => '2099']);
        $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now(), 'sold_price' => 1400000, 'sold_price_disclosed' => true]);
        $this->listing(['listing_type' => ListingType::Rental, 'rent_per_week' => 900]);
        $this->listing(['agency_id' => $this->agency->id]);

        $this->get(self::HOUSE.'/properties')->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/properties')->where('results.total', 2));
        $this->get(self::HOUSE.'/properties?beds=3')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1)->where('results.data.0.suburb', 'Dee Why'));
        $this->get(self::HOUSE.'/properties?suburb=dee')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1));
        $this->get(self::HOUSE.'/properties?max=1000000')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1));
        $this->get(self::HOUSE.'/properties?type=rent')->assertInertia(fn (AssertableInertia $page) => $page->where('results.data.0.price', '$900 per week'));
        $this->get(self::HOUSE.'/properties?sold=1')->assertInertia(fn (AssertableInertia $page) => $page->where('results.data.0.price', 'Sold for $1,400,000'));
        $this->get(self::AGENCY.'/properties')->assertInertia(fn (AssertableInertia $page) => $page->where('results.total', 1));

        $sitemap = (string) $this->get(self::HOUSE.'/sitemap.xml')->getContent();
        $this->assertSame(3, substr_count($sitemap, '/property/')); // two for sale and the rental
    }

    public function test_buyers_enquire_and_the_seller_is_told(): void
    {
        $listing = $this->listing();
        $path = app(PublicListings::class)->path($listing);

        $this->post(self::HOUSE.$path.'/enquiries', ['name' => 'Bea Buyer', 'email' => 'bea@example.test', 'phone' => '0400 111 222', 'message' => 'Is it north facing?', 'documents' => true])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $enquiry = Enquiry::acrossAgencies()->sole();
        $this->assertSame($listing->id, $enquiry->listing_id);
        $this->assertTrue($enquiry->meta['documents']);
        Notification::assertSentTo($this->seller, ListingEnquiryReceived::class, function (ListingEnquiryReceived $n) {
            $mail = $n->toMail($this->seller);

            return $mail->replyTo[0][0] === 'bea@example.test' && str_contains(implode(' ', $mail->introLines), 'contract or disclosure');
        });

        // Bots that fill the hidden field are refused.
        $this->post(self::HOUSE.$path.'/enquiries', ['name' => 'Bot', 'email' => 'bot@example.test', 'website' => 'spam'])->assertSessionHasErrors('website');
        $this->assertSame(1, Enquiry::acrossAgencies()->count());

        $this->actingAs($this->seller)->get('/seller')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listings.0.enquiryCount', 1)
            ->where('listings.0.enquiries.0.name', 'Bea Buyer')
            ->where('listings.0.url', self::HOUSE.$path)); // the full address on Soldly Homes (Sprint 70.10)
    }

    public function test_agency_listing_enquiries_go_to_the_principals(): void
    {
        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $listing = $this->listing(['agency_id' => $this->agency->id, 'seller_id' => null]);

        $this->post(self::AGENCY.app(PublicListings::class)->path($listing).'/enquiries', ['name' => 'Bea', 'email' => 'bea@example.test'])->assertSessionHasNoErrors();
        Notification::assertSentTo($principal, ListingEnquiryReceived::class);
    }

    public function test_sellers_and_agencies_mark_listings_under_offer_sold_or_withdrawn(): void
    {
        $listing = $this->listing();
        $base = "/seller/listings/{$listing->public_id}/status";

        $this->actingAs($this->seller)->post($base, ['status' => 'under_offer'])->assertSessionHasNoErrors();
        $this->assertSame(ListingStatus::UnderOffer, $listing->refresh()->status);
        $this->actingAs($this->seller)->post($base, ['status' => 'sold', 'sold_price' => 1450000, 'disclose_price' => true])->assertSessionHasNoErrors();
        $listing->refresh();
        $this->assertSame(ListingStatus::Sold, $listing->status);
        $this->assertTrue($listing->sold_price_disclosed);
        $this->get(self::HOUSE.app(PublicListings::class)->path($listing))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listing.price', 'Sold for $1,450,000')->where('listing.can_enquire', false));
        $this->actingAs($this->seller)->post($base, ['status' => 'active'])->assertForbidden(); // sold is final

        $other = User::factory()->create();
        $this->listing(['seller_id' => $other->id]); // a seller in their own right
        $this->actingAs($other)->post("/seller/listings/{$this->listing()->public_id}/status", ['status' => 'withdrawn'])->assertNotFound();

        $principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $rental = $this->listing(['agency_id' => $this->agency->id, 'seller_id' => null, 'listing_type' => ListingType::Rental, 'rent_per_week' => 700]);
        $this->actingAs($principal)->post("/agency/listings/{$rental->public_id}/status", ['status' => 'sold'])->assertSessionHasNoErrors();
        $this->assertSame(ListingStatus::Leased, $rental->refresh()->status);

        $active = $this->listing(['agency_id' => $this->agency->id, 'seller_id' => null]);
        $this->actingAs($principal)->post("/agency/listings/{$active->public_id}/status", ['status' => 'draft'])->assertSessionHasErrors('status');
    }
}
