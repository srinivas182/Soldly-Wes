<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Notifications\PackagesBelowMinimum;
use App\Domain\Marketing\PackageRules;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\PackageTemplates;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 30.2: the agency's private-selling switch, where packages publish, and the minimum price. */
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
            ->where('minimumCents', 69500));
    }

    public function test_new_agencies_start_with_private_selling_off(): void
    {
        $agency = Agency::query()->create(['name' => 'New Realty', 'slug' => 'new-realty']);

        $this->assertFalse($agency->refresh()->private_selling_enabled);
        $this->assertFalse(Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'New', 'slug' => 'new'])->offersPrivateSelling());
        $this->assertTrue(Storefront::query()->where('is_house', true)->firstOrNew([], ['is_house' => true])->forceFill(['is_house' => true])->offersPrivateSelling());
    }

    public function test_portal_packages_cannot_be_priced_below_the_minimum(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', $this->package(['channels' => ['website', 'rea']]))
            ->assertSessionHasErrors(['price' => 'Packages that publish to socialrealestate.ai, realestate.com.au or Domain start at $695. Lower the price only for a website-only package.']);

        $this->actingAs($this->principal)->post('/agency/packages', $this->package(['channels' => ['website', 'sre'], 'price' => '695']))->assertSessionHasNoErrors();
        $this->assertSame(['website', 'sre'], $this->storefront->ownPackages()->where('name', 'Portal Basic')->sole()->channels);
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

    public function test_raising_the_minimum_flags_old_packages_without_changing_them(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->put('/admin/pricing/agency-packages', ['minimum' => '1000'])->assertSessionHas('status', 'agency-packages-saved');

        $this->assertSame(100000, app(PackageRules::class)->minimumCents());
        $essentials = $this->storefront->ownPackages()->where('slug', 'essentials')->sole();
        $this->assertSame(69500, $essentials->price_cents); // unchanged
        $this->assertTrue(app(PackageRules::class)->belowMinimum($essentials));
        Notification::assertSentTo($this->principal, PackagesBelowMinimum::class, fn (PackagesBelowMinimum $n) => in_array('Essentials', $n->packages, true) && $n->minimumCents === 100000);

        $this->actingAs($this->principal)->get('/agency/packages')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('packages', fn ($rows) => collect($rows)->firstWhere('slug', 'essentials')['below_minimum'] === true
                && collect($rows)->firstWhere('slug', 'free')['below_minimum'] === false));
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('agencyPackages.minimum_cents', 100000)->has('agencyPackages.below'));
    }

    public function test_lowering_the_minimum_emails_nobody(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/agency-packages', ['minimum' => '500'])->assertSessionHas('status', 'agency-packages-saved');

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

        $this->assertSame(['website', 'rea', 'domain', 'sre'], $plus->refresh()->channels);
    }
}
