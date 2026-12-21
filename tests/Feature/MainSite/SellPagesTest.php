<?php

namespace Tests\Feature\MainSite;

use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Middleware\HandleInertiaRequests;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.7: ways to sell, websites, pricing and joining on the main site. */
class SellPagesTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.platform' => 'localhost']);
        $this->seed(AgencyPlanSeeder::class);
        $house = Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        SellerPackage::query()->create(['slug' => 'essentials', 'name' => 'Essentials', 'summary' => 'x', 'price_cents' => 85000, 'features' => ['Listed until sold'], 'active' => true, 'sort_order' => 1]);
        SellerPackage::query()->create(['slug' => 'premium', 'name' => 'Premium', 'summary' => 'x', 'price_cents' => 199500, 'features' => [], 'active' => true, 'sort_order' => 3, 'storefront_id' => $house->id]);
        SellerPackage::query()->create(['slug' => 'photos', 'name' => 'Photos', 'summary' => 'x', 'price_cents' => 34900, 'features' => [], 'active' => true, 'is_addon' => true]);
        SellerPackage::query()->create(['slug' => 'old', 'name' => 'Old', 'summary' => 'x', 'price_cents' => 10000, 'features' => [], 'active' => false]);
    }

    public function test_the_three_ways_to_sell_use_admin_prices(): void
    {
        $this->get(self::MAIN.'/sell')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/sell')->where('directoryOpen', false)); // Sprint 52.1
        $this->get(self::MAIN.'/sell/privately')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/sell-way')->where('way', 'privately')->has('packages', 2)->where('packages.0.name', 'Essentials')->has('tasks', 0));
        $this->get(self::MAIN.'/sell/agent-assisted')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('way', 'assisted')->where('tasks.0.key', 'price_review'));
        $this->get(self::MAIN.'/sell/with-an-agent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('way', 'agent')->has('packages', 0));
    }

    public function test_pricing_websites_and_join_pages(): void
    {
        $this->get(self::MAIN.'/pricing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/pricing')->has('plans', 3)->has('comparison')); // Sprint 37.2: agencies and agents first
        $this->get(self::MAIN.'/pricing/sell-it-yourself')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/sell-it-yourself')->has('packages', 2)->where('houseUrl', 'http://homes.soldly.test')
            ->where('everyPackage', FeatureCatalogue::everyPackage())->has('everyPackage', 6)); // Sprint 47.0
        $this->get(self::MAIN.'/websites')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/websites')->has('plans', 3));
        $this->get(self::MAIN.'/join')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/start'));
        $this->get('http://homes.soldly.test/pricing')->assertNotFound();
    }

    public function test_registering_interest_in_a_website_reaches_the_team(): void
    {
        $this->post(self::MAIN.'/enquiries', ['type' => 'partner', 'name' => 'Wes', 'email' => 'wes@example.com', 'phone' => '0412 345 678', 'agency_name' => 'Real Estate Geelong', 'message' => 'Interested in a website on Soldly.'])
            ->assertSessionHas('status', 'enquiry-sent');
        $this->assertDatabaseHas('partner_enquiries', ['agency_name' => 'Real Estate Geelong']);
    }

    public function test_every_main_site_page_is_now_in_the_menu(): void
    {
        $this->assertSame(['agents', 'sell', 'websites', 'pricing', 'join', 'rent-privately'], HandleInertiaRequests::brand()['mainPages']);
    }
}
