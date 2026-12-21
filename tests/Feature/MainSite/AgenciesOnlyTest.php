<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\Checkout\SellerCheckout;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 52.1: Soldly is SaaS for agencies only. HQ sells nothing to owners; owners are sent to agencies. */
class AgenciesOnlyTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = 'http://localhost';

    private const HOUSE = 'http://homes.soldly.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.hq_private_sales' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.platform' => 'localhost']);
        $this->seed([AgencyPlanSeeder::class, SellerPackageSeeder::class]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
    }

    public function test_owners_on_the_main_site_are_sent_to_local_agencies(): void
    {
        $this->get(self::MAIN.'/sell')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/sell')->where('directoryOpen', false));
        foreach (['/sell/privately', '/sell/agent-assisted', '/sell/with-an-agent', '/pricing/sell-it-yourself', '/rent-out-privately'] as $old) {
            $this->get(self::MAIN.$old)->assertRedirect('/sell');
        }
        $this->get(self::MAIN.'/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('platform/home')->missing('packages'));
    }

    public function test_the_house_storefront_no_longer_sells_but_its_listings_still_open(): void
    {
        foreach (['/', '/estimate', '/guides'] as $path) {
            $this->get(self::HOUSE.$path)->assertRedirect('http://localhost/sell');
        }
        // Listing pages, scam advice and sign-in are not selling pages: they answer as before.
        $this->get(self::HOUSE.'/property/no-such-home')->assertNotFound();
        $this->get(self::HOUSE.'/staying-safe')->assertOk();
    }

    public function test_hq_takes_no_new_seller_orders_and_no_package_credits(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::factory()->create(['agency_id' => null, 'seller_id' => $seller->id]);

        try {
            app(SellerCheckout::class)->createOrder($listing, $seller, 'plus', [], null);
            $this->fail('HQ took a seller order.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('no longer sells packages to home owners', (string) $e->validator->errors()->first('package'));
        }
        $this->assertDatabaseCount('orders', 0);

        $this->actingAs($seller)->get(self::MAIN.'/packages/buy')->assertRedirect('/sell');
        $this->actingAs($seller)->post(self::MAIN.'/packages/buy', ['package' => 'plus', 'street_address' => '1 Test St', 'place' => 'Geelong'])->assertRedirect('/sell');
    }

    public function test_an_agencys_own_checkout_is_unchanged(): void
    {
        $agency = Agency::factory()->create();
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $listing = Listing::factory()->create(['agency_id' => $agency->id]);

        $this->assertSame($storefront->id, app(SellerCheckout::class)->storefrontFor($listing)->id);
    }

    public function test_find_a_soldly_agency_opens_at_ten_listed_agencies(): void
    {
        $directory = app(AgentDirectory::class);
        $this->assertFalse($directory->isOpen());

        foreach (range(1, AgentDirectory::OPEN_AT) as $i) {
            $agency = Agency::factory()->create(['status' => 'active']);
            Storefront::query()->create(['agency_id' => $agency->id, 'name' => "Agency {$i}", 'slug' => "agency-{$i}", 'show_on_main_site' => true, 'status' => 'active']);
        }
        Cache::forget('directory:agency-count');

        $this->assertTrue($directory->isOpen());
        $this->get(self::MAIN.'/sell')->assertInertia(fn (AssertableInertia $page) => $page->where('directoryOpen', true));
    }
}
