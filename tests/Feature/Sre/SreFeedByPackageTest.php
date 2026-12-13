<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Sre\SreFeed;
use App\Domain\Sre\SreOrder;
use App\Domain\Sre\SrePackages;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalAccounts;
use App\Domain\Syndication\PortalStatus;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 31.2: the SRE feed follows the package bought; SRE packages ordered from the listing. */
class SreFeedByPackageTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $agent;

    private Portal $sre;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'sre.packages_driver' => 'stub']);
        Http::preventStrayRequests();
        Notification::fake();
        $this->seed([PortalSeeder::class, SellerPackageSeeder::class]);
        Storefront::query()->firstOrCreate(['is_house' => true], ['name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->sre = Portal::query()->where('key', 'socialrealestate')->firstOrFail();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->agent->id, 'status' => ListingStatus::Active,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '4', 'street_name' => 'Pine Lane',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'headline' => 'Sunny home', 'description' => 'Three bedrooms close to the beach, with a north-facing deck and a big garden for the kids.',
            ...$attributes,
        ]);
    }

    private function withPhoto(Listing $listing): Listing
    {
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    private function soldlyPackage(string $slug = 'plus'): SellerPackage
    {
        $package = SellerPackage::query()->whereNull('storefront_id')->where('slug', $slug)->firstOrFail();
        $package->forceFill(['includes_sre' => true])->save();

        return $package;
    }

    private function agencyPackage(array $channels): SellerPackage
    {
        return SellerPackage::query()->create([
            'storefront_id' => Storefront::query()->where('agency_id', $this->agency->id)->value('id'), 'slug' => 'harbour-'.implode('-', $channels),
            'name' => 'Harbour', 'summary' => 'Ours', 'price_cents' => 89500, 'billing_note' => 'Until sold', 'features' => ['x'], 'channels' => $channels,
        ]);
    }

    private function defaultKeys(Listing $listing): array
    {
        return array_map(fn (Portal $p) => $p->key, app(PortalStatus::class)->defaults($listing));
    }

    public function test_sre_follows_the_package_bought(): void
    {
        $private = $this->listing(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'lead_agent_id' => null, 'seller_package_id' => $this->soldlyPackage()->id]);
        $this->assertTrue(SreFeed::wants($private));
        $this->assertTrue(SreFeed::paidBySoldly($private));
        $this->assertContains('socialrealestate', $this->defaultKeys($private)); // no SRE membership needed: Soldly pays

        $withChannel = $this->listing(['seller_package_id' => $this->agencyPackage(['website', 'rea', 'sre'])->id]);
        $this->assertTrue(SreFeed::wants($withChannel));
        $this->assertFalse(SreFeed::paidBySoldly($withChannel));

        $without = $this->listing(['seller_package_id' => $this->agencyPackage(['website', 'rea'])->id]);
        $this->assertFalse(SreFeed::wants($without));
        $this->assertNotContains('socialrealestate', $this->defaultKeys($without));

        // No package: the agency's SRE feed switch decides.
        $agencyRun = $this->listing();
        $this->assertFalse(SreFeed::wants($agencyRun));
        $this->agency->forceFill(['sre_feed' => true])->save();
        $this->assertTrue(SreFeed::wants($agencyRun));
    }

    public function test_the_connector_sends_soldly_paid_listings_and_takes_down_others(): void
    {
        config(['sre.base_url' => 'https://sre.test', 'sre.client_secret' => 'sre-secret', 'sre.events_secret' => 'events-secret', 'sre.webhook_url' => 'https://sre.test/api/partner/v1/soldly/events']);
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        Http::fake(['sre.test/*' => Http::response('', 202)]);
        $this->artisan('soldly:sre:install')->assertSuccessful();
        config(['syndication.house_agency_id' => (string) Agency::factory()->create(['name' => 'Partner Realty'])->id]);
        $private = $this->withPhoto($this->listing(['agency_id' => null, 'seller_id' => User::factory()->create()->id, 'lead_agent_id' => null, 'seller_package_id' => $this->soldlyPackage()->id]));
        $state = ListingPortalState::query()->create(['listing_id' => $private->id, 'portal_id' => $this->sre->id, 'status' => PortalListingStatus::Queued]);
        (new SendToPortal($state->id))->handle(app(ConnectorRegistry::class), app(PortalChecks::class), app(PortalAccounts::class));
        $state->refresh();
        $this->assertSame(PortalListingStatus::Sending, $state->status, (string) $state->last_error.' '.json_encode($state->problems));

        // Moving to a package without SRE takes it down.
        $private->forceFill(['seller_package_id' => SellerPackage::query()->where('slug', 'free')->value('id')])->save();
        SreFeed::sync($private);
        $this->assertSame(PortalListingStatus::Removed, $state->refresh()->status);
    }

    public function test_an_agent_orders_an_sre_package_from_the_listing(): void
    {
        $listing = $this->listing(['seller_package_id' => $this->agencyPackage(['website', 'sre'])->id]);

        $this->actingAs($this->agent)->get("/agency/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->has('listing.sre_packages.packages', 3)->where('listing.sre_packages.feed', true));

        $this->actingAs($this->agent)->post("/agency/listings/{$listing->public_id}/sre-order", ['package' => 'sre-boost'])->assertSessionHasNoErrors()->assertRedirect();
        $order = SreOrder::query()->sole();
        $this->assertSame('FlexSale Boost', $order->name);
        $this->assertSame(39900, $order->price_cents);
        $this->assertSame($this->agent->id, $order->user_id);

        $this->actingAs($this->agent)->post("/agency/listings/{$listing->public_id}/sre-order", ['package' => 'sre-boost'])->assertSessionHasErrors(['package']);
        $this->actingAs($this->agent)->post("/agency/listings/{$listing->public_id}/sre-order", ['package' => 'made-up'])->assertSessionHasErrors(['package']);
    }

    public function test_the_agencys_default_package_is_ordered_for_new_listings(): void
    {
        $this->actingAs($this->agent)->put('/agency/sre/default-package', ['package' => 'sre-flex'])->assertSessionHasNoErrors();
        $this->assertSame('sre-flex', $this->agency->refresh()->sre_default_package);
        $this->actingAs($this->agent)->get('/agency/portals')->assertInertia(fn (AssertableInertia $page) => $page->where('srePackages.default', 'sre-flex'));

        $listing = $this->listing();
        $order = app(SrePackages::class)->orderDefault($listing);
        $this->assertSame('sre-flex', $order?->package_id);
        $this->assertNull(app(SrePackages::class)->orderDefault($listing)); // once
    }

    public function test_on_the_live_site_the_picker_waits_for_the_admin_switch(): void
    {
        config(['sre.packages_driver' => 'api', 'sre.base_url' => 'https://sre.test', 'sre.client_secret' => 'sre-secret']);
        $listing = $this->listing();
        $this->assertNull(app(SrePackages::class)->forListing($listing));
        $this->actingAs($this->agent)->post("/agency/listings/{$listing->public_id}/sre-order", ['package' => 'sre-flex'])->assertSessionHasErrors(['package']);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/sre-packages', ['enabled' => true])->assertRedirect();
        Http::fake([
            'sre.test/oauth/token' => Http::response(['access_token' => 'server-token', 'expires_in' => 3600]),
            'sre.test/api/partner/v1/packages' => Http::response(['data' => [['id' => 'flex', 'name' => 'FlexSale', 'price_cents' => 19900, 'summary' => 'Until sold']]]),
            'sre.test/api/partner/v1/orders' => Http::response(['id' => 'ord_1', 'status' => 'active'], 201),
        ]);
        $this->actingAs($this->agent)->post("/agency/listings/{$listing->public_id}/sre-order", ['package' => 'flex'])->assertSessionHasNoErrors();
        $this->assertSame(['ord_1', 'active'], [SreOrder::query()->sole()->external_id, SreOrder::query()->sole()->status]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/orders') && $r['listing_id'] === $listing->public_id && $r['package_id'] === 'flex');
    }
}
