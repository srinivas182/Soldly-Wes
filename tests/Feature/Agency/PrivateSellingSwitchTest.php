<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\PackageTemplates;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 30.2: the agency's private-selling switch and where packages publish. Agencies set their own prices (15C.1). */
class PrivateSellingSwitchTest extends BillingTestCase
{
    private Agency $agency;

    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SellerPackageSeeder::class);
        Notification::fake();
        $this->agency = Agency::factory()->create();
        $this->storefront = Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour Private Sale', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        app(PackageTemplates::class)->copyTo($this->storefront);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function package(array $overrides = []): array
    {
        return ['name' => 'Portal Basic', 'summary' => 'Listed on the portals', 'price' => '600', 'billing_note' => 'Until sold', 'features' => ['realestate.com.au'], ...$overrides];
    }

    public function test_switching_private_selling_off_hides_packages_from_sellers(): void
    {
        $this->get('http://harbour.stores.soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page->has('packages', 4));

        $this->actingAs($this->principal)->put('/agency/packages/private-selling', ['private_selling_enabled' => false])
            ->assertSessionHas('status', 'private-selling-off');
        $this->assertFalse($this->agency->refresh()->private_selling_enabled);
        auth()->logout();

        $this->get('http://harbour.stores.soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page->has('packages', 0));
        $this->actingAs($this->principal)->get('/agency/packages')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('privateSelling', false)
            ->missing('minimumCents'));
    }

    public function test_new_agencies_start_with_private_selling_off(): void
    {
        $agency = Agency::query()->create(['name' => 'New Realty', 'slug' => 'new-realty']);

        $this->assertFalse($agency->refresh()->private_selling_enabled);
        $this->assertFalse(Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'New', 'slug' => 'new'])->offersPrivateSelling());
        $this->assertTrue(Storefront::query()->where('is_house', true)->firstOrNew([], ['is_house' => true])->forceFill(['is_house' => true])->offersPrivateSelling());
    }

    public function test_agencies_price_portal_packages_as_they_like(): void
    {
        // Sprint 15C.1: HQ no longer sets a minimum; a $600 portal package is the agency's call.
        $this->actingAs($this->principal)->post('/agency/packages', $this->package(['channels' => ['website', 'rea']]))->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/packages', $this->package(['name' => 'SRE Lite', 'channels' => ['website', 'sre'], 'price' => '99']))->assertSessionHasNoErrors();
        $this->assertSame(['rea', 'website'], $this->storefront->ownPackages()->where('name', 'Portal Basic')->sole()->channels);
        $this->assertSame(9900, $this->storefront->ownPackages()->where('name', 'SRE Lite')->sole()->price_cents);
    }

    public function test_website_only_packages_and_add_ons_can_be_any_price(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', $this->package(['name' => 'Website only', 'price' => '0', 'channels' => ['website']]))->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->post('/agency/packages', $this->package(['name' => 'Drone', 'price' => '99', 'is_addon' => true, 'channels' => ['rea']]))->assertSessionHasNoErrors();

        $this->assertSame(['website'], $this->storefront->ownPackages()->where('name', 'Website only')->sole()->channels);
        $this->assertNull($this->storefront->ownPackages()->where('name', 'Drone')->sole()->channels); // add-ons publish nowhere themselves
    }

    public function test_sellers_see_where_each_package_is_listed(): void
    {
        $this->get('http://harbour.stores.soldly.test/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('packages.0.channels', ['website'])
            ->where('packages.1.channels', ['website', 'rea', 'domain']));
    }

    public function test_hq_has_no_minimum_price_setting_any_more(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/admin/pricing/agency-packages', ['minimum' => '1000'])->assertStatus(405); // the route is gone
        $this->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->missing('agencyPackages'));
        Notification::assertNothingSent();
    }

    public function test_only_the_agency_can_switch_its_private_selling(): void
    {
        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->put('/agency/packages/private-selling', ['private_selling_enabled' => false])->assertForbidden();
        $this->assertTrue($this->agency->refresh()->private_selling_enabled);
    }

    public function test_admin_sets_where_soldlys_packages_are_listed(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $plus = SellerPackage::query()->whereNull('storefront_id')->where('slug', 'plus')->sole();

        $this->actingAs($admin)->put("/admin/pricing/packages/{$plus->id}", [
            'name' => 'Plus', 'summary' => 'More', 'price' => '1450', 'billing_note' => 'Until sold', 'features' => ['Portals'],
            'highlighted' => true, 'active' => true, 'channels' => ['sre', 'website', 'rea', 'domain'],
        ])->assertSessionHas('status', 'package-saved');

        $this->assertSame(['sre', 'rea', 'domain', 'website'], $plus->refresh()->channels);
    }
}
