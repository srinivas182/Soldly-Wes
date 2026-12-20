<?php

namespace Tests\Feature\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\PackageServices;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\PackageTemplates;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestCase;

/** Sprint 15C.2: each package says who does the work; sellers read it on the card. */
class PackageServiceLevelsTest extends BillingTestCase
{
    private Storefront $storefront;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $agency = Agency::factory()->create(['private_selling_enabled' => true]);
        $this->storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Geelong Sell', 'slug' => 'geelong']);
        $this->principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
    }

    /** @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return ['name' => 'Assisted', 'summary' => 'We help where it counts', 'price' => '1950', 'billing_note' => 'Until sold', 'features' => ['Signboard'], 'channels' => ['website', 'rea'], ...$over];
    }

    public function test_agencies_choose_who_does_the_work_and_sellers_see_the_jobs(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', $this->form([
            'service_level' => 'assisted', 'agent_jobs' => ['negotiate', 'open_homes', 'not-a-job'],
        ]))->assertSessionHasErrors('agent_jobs.2');

        $this->post('/agency/packages', $this->form(['service_level' => 'assisted', 'agent_jobs' => ['negotiate', 'open_homes']]))->assertSessionHasNoErrors();
        $assisted = $this->storefront->ownPackages()->where('name', 'Assisted')->sole();
        $this->assertSame(['open_homes', 'negotiate'], $assisted->agent_jobs); // fixed order
        $this->assertSame(['Your agent hosts the open homes', 'Your agent negotiates the offers for you'], array_slice($assisted->toPublicArray()['included'], 0, 2));
        $this->assertTrue(PackageServices::agentRunsInspections($assisted));

        $this->post('/agency/packages', $this->form(['name' => 'Full', 'service_level' => 'full', 'agent_jobs' => ['photos']]))->assertSessionHasNoErrors();
        $full = $this->storefront->ownPackages()->where('name', 'Full')->sole();
        $this->assertNull($full->agent_jobs);
        $this->assertCount(count(PackageServices::JOBS), $full->toPublicArray()['agent_jobs']);

        $this->post('/agency/packages', $this->form(['name' => 'Yourself', 'service_level' => 'diy', 'agent_jobs' => ['photos']]))->assertSessionHasNoErrors();
        $diy = $this->storefront->ownPackages()->where('name', 'Yourself')->sole();
        $this->assertSame([], $diy->toPublicArray()['agent_jobs']);
        $this->assertSame('You run the inspections and talk to buyers; we list and market your home', $diy->toPublicArray()['included'][0]);
        $this->assertFalse(PackageServices::agentRunsInspections($diy));

        $this->get('/agency/packages')->assertInertia(fn (AssertableInertia $page) => $page->where('levels.full', 'Agent sells it')->where('jobs.negotiate', 'Negotiate offers'));
    }

    public function test_editing_without_the_service_fields_keeps_them_and_add_ons_have_no_jobs(): void
    {
        $this->actingAs($this->principal)->post('/agency/packages', $this->form(['service_level' => 'assisted', 'agent_jobs' => ['photos']]));
        $package = $this->storefront->ownPackages()->where('name', 'Assisted')->sole();
        $this->put("/agency/packages/{$package->id}", $this->form(['price' => '2100']))->assertSessionHasNoErrors(); // an older form
        $this->assertSame(['photos'], $package->fresh()->agent_jobs);

        $this->post('/agency/packages', $this->form(['name' => 'Drone', 'is_addon' => true, 'service_level' => 'assisted', 'agent_jobs' => ['photos']]));
        $addon = $this->storefront->ownPackages()->where('name', 'Drone')->sole();
        $this->assertNull($addon->agent_jobs);
        $this->assertSame([], PackageServices::sellerLines($addon));
    }

    public function test_existing_packages_change_nothing_for_sellers(): void
    {
        $old = SellerPackage::query()->create(['storefront_id' => $this->storefront->id, 'slug' => 'old', 'name' => 'Old', 'summary' => 'x', 'price_cents' => 100000, 'billing_note' => 'Until sold', 'features' => ['A']]);
        $old->refresh();
        $this->assertSame('assisted', $old->service_level);
        $this->assertSame([], PackageServices::sellerLines($old));

        $hq = SellerPackage::query()->create(['slug' => 'hq', 'name' => 'HQ', 'summary' => 'x', 'price_cents' => 50000, 'billing_note' => 'Until sold', 'features' => ['A'], 'service_level' => 'diy']);
        $this->assertSame([], PackageServices::sellerLines($hq)); // Soldly's own say it in their own words
    }

    /** Sprint 48.23: Soldly's sell-it-yourself packages, and what new agencies copy, say "You sell it". */
    public function test_soldlys_own_packages_and_new_agencies_copies_are_you_sell_it(): void
    {
        SellerPackage::query()->delete();
        $this->seed(SellerPackageSeeder::class);
        $levels = SellerPackage::query()->whereNull('storefront_id')->where('is_addon', false)->pluck('service_level', 'slug')->all();
        $this->assertSame('diy', $levels['free']);
        $this->assertSame('diy', $levels['essentials']);
        $this->assertSame('diy', $levels['plus']);
        $this->assertSame('diy', $levels['landlord-essentials']);
        $this->assertSame('assisted', $levels['assisted']);

        $storefront = Storefront::query()->create(['agency_id' => Agency::factory()->create()->id, 'name' => 'Coastal', 'slug' => 'coastal-copy']);
        app(PackageTemplates::class)->copyTo($storefront);
        $this->assertSame('diy', SellerPackage::query()->where('storefront_id', $storefront->id)->where('slug', 'essentials')->value('service_level'));

        // Rows made before the fix are corrected, unless the agency has chosen jobs.
        SellerPackage::query()->where('storefront_id', $storefront->id)->where('slug', 'plus')->update(['service_level' => 'assisted']);
        SellerPackage::query()->where('storefront_id', $storefront->id)->where('slug', 'essentials')->update(['service_level' => 'assisted', 'agent_jobs' => json_encode(['photos'])]);
        (require database_path('migrations/2027_05_25_000100_set_diy_package_levels.php'))->up();
        $this->assertSame('diy', SellerPackage::query()->where('storefront_id', $storefront->id)->where('slug', 'plus')->value('service_level'));
        $this->assertSame('assisted', SellerPackage::query()->where('storefront_id', $storefront->id)->where('slug', 'essentials')->value('service_level'));
    }
}
