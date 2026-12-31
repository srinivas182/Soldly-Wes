<?php

namespace Tests\Feature\Listing;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Demo\DemoFloorPlan;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Preview\PreviewLink;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 44.3: see the listing as buyers will before it goes live, share it privately, and let vendors approve. */
class ListingPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seller = User::factory()->create();
        $this->listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $this->seller->id, 'category' => PropertyCategory::Residential, 'headline' => 'Sunny home', 'bedrooms' => 3]);
        ListingMedia::query()->create(['listing_id' => $this->listing->id, 'type' => 'photo', 'disk' => 'local', 'path' => 'p/original.jpg', 'position' => 1, 'is_digitally_altered' => true,
            'variant_paths' => ['original' => 'p/original.jpg', 'thumb' => 'p/thumb.jpg', 'medium' => 'p/medium.jpg', 'large' => 'p/large.jpg']]);
    }

    public function test_the_seller_sees_the_draft_as_buyers_will_with_the_checks_and_a_private_noindex_page(): void
    {
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/preview")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('storefront/property')
                ->where('listing.headline', 'Sunny home')
                ->where('listing.photos.0.altered', true)
                ->where('listing.photos.0.src', fn (string $src) => ! str_starts_with($src, '/listing-photos/')) // short-lived links, as the draft isn't public
                ->where('preview.mode', 'studio')
                ->where('preview.vendorCanApprove', false)
                ->has('preview.checks')
                ->where('preview.checks', fn ($checks) => collect($checks)->contains(fn ($c) => $c['key'] === 'altered')));

        $other = User::factory()->create();
        $this->actingAs($other)->get("/seller/listings/{$this->listing->public_id}/preview")->assertForbidden();
    }

    /** Sprint 51.4: the page says who is selling and shows similar homes; the phone view loads the page alone. */
    public function test_the_page_shows_who_sells_it_and_similar_homes_and_the_phone_view_has_no_bar(): void
    {
        $this->listing->forceFill(['show_seller_phone' => true])->save();
        $this->seller->forceFill(['phone' => '0400 111 222'])->save();
        $similar = Listing::factory()->active()->create(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'suburb_id' => $this->listing->suburb_id,
            'postcode' => $this->listing->postcode, 'listing_type' => $this->listing->listing_type]);

        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/preview")
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('listing.contact.kind', 'seller')
                ->where('listing.contact.phone', null) // Sprint 71.5: never the seller's own mobile, even with the old switch on
                ->where('listing.similar.0.id', $similar->public_id)
                ->where('preview.mode', 'studio'));
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/preview?frame=1")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('preview', ['mode' => 'frame', 'back' => "/seller/listings/{$this->listing->public_id}/edit"]));
    }

    /** Sprint 51.4: the listing page uses the design of the website it belongs to, here SoldSolo's own for a private sale. */
    public function test_the_page_follows_the_website_design_in_the_preview_too(): void
    {
        $house = Storefront::query()->create(['name' => 'SoldSolo', 'slug' => 'home', 'is_house' => true, 'primary_color' => '#1F5C4A']);
        $preview = fn () => $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/preview?frame=1");
        $preview()->assertInertia(fn (AssertableInertia $p) => $p->where('listing.design.look', null)->where('listing.design.primary', '#1F5C4A'));

        SitePage::query()->create(['site' => SiteBuilder::forStorefront($house), 'slug' => '', 'title' => 'Home',
            'draft' => ['sections' => [], 'seo' => [], 'look' => 'boutique'], 'published' => ['sections' => [], 'seo' => [], 'look' => 'prestige']]);
        $this->assertSame('prestige', $house->look()); // what visitors see, not the draft
        $preview()->assertInertia(fn (AssertableInertia $p) => $p->where('listing.design.look', 'prestige'));
    }

    public function test_demo_floor_plans_are_drawn_to_the_home(): void
    {
        $plan = DemoFloorPlan::draw(4, 2, true);
        $this->assertStringStartsWith("\x89PNG", $plan);
        $this->assertSame([1600, 1100], array_slice((array) getimagesizefromstring($plan), 0, 2));
    }

    public function test_a_shared_link_works_for_seven_days_and_sellers_links_cannot_approve(): void
    {
        $res = $this->actingAs($this->seller)->postJson("/seller/listings/{$this->listing->public_id}/preview-link")->assertOk()->assertJsonPath('can_approve', false);
        $path = parse_url((string) $res->json('url'), PHP_URL_PATH);
        auth()->logout();

        $this->get((string) $path)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('preview.mode', 'shared')->where('preview.canApprove', false));
        $this->post($path.'/approve', ['name' => 'Someone', 'confirm' => '1'])->assertForbidden();

        $this->travel(8)->days();
        $this->get((string) $path)->assertNotFound();
    }

    public function test_the_vendor_approves_an_agency_listing_from_the_link_once(): void
    {
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'lead_agent_id' => $agent->id, 'headline' => 'Agency home']);
        $url = (string) $this->actingAs($agent)->postJson("/agency/listings/{$listing->public_id}/preview-link")->assertOk()->assertJsonPath('can_approve', true)->json('url');
        $path = (string) parse_url($url, PHP_URL_PATH);
        auth()->logout();

        $this->post($path.'/approve', ['name' => 'Sunil Vendor'])->assertSessionHasErrors('confirm');
        $this->post($path.'/approve', ['name' => 'Sunil Vendor', 'confirm' => '1'])->assertSessionHasNoErrors();
        $this->post($path.'/approve', ['name' => 'Someone Else', 'confirm' => '1']);
        $this->assertSame('Sunil Vendor', PreviewLink::query()->sole()->approved_name);

        $this->actingAs($agent)->get("/agency/listings/{$listing->public_id}/preview")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('preview.approval.name', 'Sunil Vendor')->where('preview.vendorCanApprove', true));
    }

    public function test_unknown_links_are_not_found(): void
    {
        $this->get('/preview/'.str_repeat('a', 40))->assertNotFound();
    }

    /** Sprint 71.9 (Parul, 31 Dec set 3): photos and floor plans open on their own page from the preview too. */
    public function test_the_preview_has_its_own_photos_page(): void
    {
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/preview")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('listing.photos_url', "/seller/listings/{$this->listing->public_id}/preview/photos"));
        $this->actingAs($this->seller)->get("/seller/listings/{$this->listing->public_id}/preview/photos")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('storefront/property-photos')
                ->where('listingUrl', "/seller/listings/{$this->listing->public_id}/preview")->has('photos')->has('floorPlans'));
        $this->actingAs(User::factory()->create())->get("/seller/listings/{$this->listing->public_id}/preview/photos")->assertForbidden();
    }
}
