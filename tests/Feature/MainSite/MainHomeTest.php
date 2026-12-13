<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Site\MainSiteNav;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Demo\DemoController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.2: the main site's front door. */
class MainHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost']);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
    }

    private function listing(?int $agencyId, string $headline): Listing
    {
        return Listing::factory()->create([
            'agency_id' => $agencyId, 'seller_id' => User::factory()->create()->id, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'headline' => $headline, 'price_mode' => 'exact', 'price_min' => 900000, 'price_max' => null, 'show_price' => true,
            'sale_method' => SaleMethod::PrivateTreaty, 'listed_at' => now(),
        ]);
    }

    public function test_home_shows_latest_homes_the_cheapest_private_package_and_search_schema(): void
    {
        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        foreach (range(1, 7) as $i) {
            $this->listing($i % 2 ? null : $agency->id, "Home {$i}");
        }
        SellerPackage::query()->create(['slug' => 'free', 'name' => 'Free', 'summary' => 'x', 'price_cents' => 0, 'features' => [], 'active' => true]);
        SellerPackage::query()->create(['slug' => 'essentials', 'name' => 'Essentials', 'summary' => 'x', 'price_cents' => 69500, 'features' => [], 'active' => true]);
        SellerPackage::query()->create(['slug' => 'old', 'name' => 'Old', 'summary' => 'x', 'price_cents' => 1000, 'features' => [], 'active' => false]);

        $this->get('http://localhost/')->assertOk()
            ->assertSee('"@type":"SearchAction"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('platform/main-home')
                ->has('latest', 6)
                ->where('totalForSale', 7)
                ->where('privateFrom', 695)
                ->where('houseUrl', 'http://homes.soldly.test/'));
    }

    public function test_the_agency_page_moved_to_for_agents_with_its_own_address(): void
    {
        $this->get('http://localhost/for-agents')->assertOk()
            ->assertSee('<link rel="canonical" href="http://localhost/for-agents"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('platform/home'));
    }

    public function test_main_site_pages_are_listed_only_once_built(): void
    {
        $pages = HandleInertiaRequests::brand()['mainPages'];
        $this->assertIsArray($pages);
        // Each page is listed exactly when its route exists.
        foreach (MainSiteNav::PAGES as $key => $route) {
            $this->assertSame(Route::has($route), in_array($key, $pages, true));
        }
    }

    public function test_buy_offers_home_alerts_on_soldsolos_own_storefront(): void
    {
        $this->get('http://localhost/buy')->assertInertia(fn (AssertableInertia $page) => $page->where('alertsUrl', 'http://homes.soldly.test/buyer-alerts'));
        $this->get('http://localhost/rent')->assertInertia(fn (AssertableInertia $page) => $page->where('alertsUrl', null));
    }

    public function test_demo_bar_has_no_reset_time_when_the_nightly_reset_is_paused(): void
    {
        config(['soldly.demo.enabled' => true, 'soldly.demo.nightly_reset' => false]);
        $shared = DemoController::shared();
        $this->assertIsArray($shared);
        $this->assertArrayHasKey('resets_at', $shared);
        $this->assertNull($shared['resets_at']);

        config(['soldly.demo.nightly_reset' => true]);
        $this->assertIsString(DemoController::shared()['resets_at'] ?? null);
    }
}
