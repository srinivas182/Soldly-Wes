<?php

namespace Tests\Feature\Storefront;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Enums\StorefrontStatus;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StorefrontRoutingTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSE = 'http://homes.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'soldly.domains.platform' => 'localhost',
            'soldly.domains.platform_aliases' => ['127.0.0.1'],
            'soldly.domains.house' => 'homes.soldly.test',
            'soldly.domains.storefront_base' => 'stores.soldly.test',
        ]);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class, StorefrontSeeder::class]);
    }

    private function agencyStorefront(string $slug, array $attributes = []): Storefront
    {
        $agency = Agency::factory()->create(['name' => ucfirst($slug).' Realty', 'status' => AgencyStatus::Active]);

        return Storefront::query()->create([
            'agency_id' => $agency->id,
            'name' => ucfirst($slug).' Private Sale',
            'slug' => $slug,
            'primary_color' => '#1E3A5F',
            ...$attributes,
        ]);
    }

    public function test_platform_domain_serves_the_main_site_home_and_the_agency_page(): void
    {
        $this->get('http://localhost/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/home')
            ->where('storefront', null));

        $this->get('http://www.localhost/')->assertInertia(fn (AssertableInertia $page) => $page->component('platform/home'));
        $this->get('http://127.0.0.1/')->assertInertia(fn (AssertableInertia $page) => $page->component('platform/home'));
        $this->get('http://localhost/for-agents')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/audience')); // Sprint 36.3
    }

    public function test_house_domain_serves_soldlys_own_storefront_with_its_packages(): void
    {
        $this->get(self::HOUSE.'/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('storefront/home')
            ->where('storefront.is_house', true)
            ->where('storefront.name', 'SoldSolo Homes')
            ->has('packages', 4)
            ->where('packages.0.slug', 'free')
            ->where('savings.commission_rate', 0.025)
            ->where('savings.package_name', 'Plus')
            ->where('savings.package_price_cents', 129500)
            ->where('partners', [])
            ->where('startUrl', '/estimate'));
    }

    public function test_agency_storefront_is_served_on_its_subdomain_and_own_domain(): void
    {
        $this->agencyStorefront('northbank', ['domain' => 'sell.northbank.test']);

        // The SoldSolo address redirects to the agency's own domain (Sprint 12.4).
        $this->get('http://northbank.stores.soldly.test/properties?page=2')->assertStatus(301)->assertRedirect('http://sell.northbank.test/properties?page=2');
        foreach (['http://sell.northbank.test/'] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('storefront/home')
                ->where('storefront.is_house', false)
                ->where('storefront.agency_name', 'Northbank Realty')
                ->where('storefront.primary_color', '#1E3A5F')
                ->has('packages', 0));
        }
    }

    public function test_agency_storefront_shows_only_its_own_packages(): void
    {
        $storefront = $this->agencyStorefront('northbank');
        SellerPackage::query()->create([
            'storefront_id' => $storefront->id, 'slug' => 'diy', 'name' => 'DIY', 'summary' => 'Do it yourself',
            'price_cents' => 49900, 'features' => ['Portals'],
        ]);

        $this->get('http://northbank.stores.soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('packages', 1)
            ->where('packages.0.slug', 'diy')
            ->where('savings.package_price_cents', 49900));

        $this->get(self::HOUSE.'/')->assertInertia(fn (AssertableInertia $page) => $page->has('packages', 4));
    }

    public function test_unknown_hosts_and_paused_storefronts_get_not_found(): void
    {
        $this->get('http://evil.example.test/')->assertNotFound();
        $this->get('http://nobody.stores.soldly.test/')->assertNotFound();
        $this->get('http://a.b.stores.soldly.test/')->assertNotFound();

        $this->agencyStorefront('paused', ['status' => StorefrontStatus::Paused]);
        $this->get('http://paused.stores.soldly.test/')->assertNotFound();
    }

    public function test_health_check_answers_on_any_host(): void
    {
        $this->get('http://evil.example.test/health')->assertOk();
    }

    public function test_agency_site_pages_are_not_served_on_storefronts(): void
    {
        foreach (['/demo', '/about', '/help', '/contact', '/admin'] as $path) {
            $this->get(self::HOUSE.$path)->assertNotFound();
        }

        $this->actingAs(User::factory()->superAdmin()->withTwoFactor()->create())
            ->get(self::HOUSE.'/admin/pricing')->assertNotFound();
        $this->post(self::HOUSE.'/enquiries', [])->assertNotFound();
    }

    public function test_legal_pages_and_sign_in_work_on_storefronts(): void
    {
        $this->get(self::HOUSE.'/privacy')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('legal/privacy')
            ->where('storefront.is_house', true));
        $this->get(self::HOUSE.'/login')->assertOk();
    }

    public function test_partner_agencies_appear_on_the_house_storefront_only_when_there_are_enough(): void
    {
        $this->agencyStorefront('alpha');
        $this->agencyStorefront('bravo');

        $this->get(self::HOUSE.'/')->assertInertia(fn (AssertableInertia $page) => $page->where('partners', []));

        $this->agencyStorefront('charlie');
        $this->agencyStorefront('delta', ['status' => StorefrontStatus::Paused]);

        $this->get(self::HOUSE.'/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('partners', 3)
            ->where('partners.0.name', 'Alpha Realty')
            ->where('partners.0.url', 'http://alpha.stores.soldly.test/'));

        $this->get('http://alpha.stores.soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page->where('partners', []));
    }

    public function test_storefront_urls_use_own_domain_house_domain_or_subdomain(): void
    {
        $house = Storefront::query()->where('is_house', true)->sole();
        $this->assertSame('homes.soldly.test', $house->host());

        $own = $this->agencyStorefront('own', ['domain' => 'sell.own.test']);
        $this->assertSame('http://sell.own.test/listings', $own->url('listings'));

        $sub = $this->agencyStorefront('sub');
        $this->assertSame('sub.stores.soldly.test', $sub->host());
    }
}
