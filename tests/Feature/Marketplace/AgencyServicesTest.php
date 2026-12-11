<?php

namespace Tests\Feature\Marketplace;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketplace\MarketplaceDirectory;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AgencyServicesTest extends TestCase
{
    use MarketplaceFixtures, RefreshDatabase;

    private Suburb $seaview;

    private Suburb $hillcrest;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test']);
        $this->seed(AgencyPlanSeeder::class);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $this->seaview = Suburb::factory()->create(['name' => 'Seaview', 'postcode' => '3999', 'state' => 'VIC', 'latitude' => '-37.8000000', 'longitude' => '145.0000000']);
        $this->hillcrest = Suburb::factory()->create(['name' => 'Hillcrest', 'postcode' => '3998', 'state' => 'VIC', 'latitude' => '-37.8200000', 'longitude' => '145.0200000']);
    }

    public function test_an_agency_prices_its_tasks_sets_its_area_and_accepts_the_terms(): void
    {
        $agency = Agency::factory()->create();
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $admin = User::factory()->memberOf($agency, AgencyRole::Admin)->create();
        $agentUser = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        $noLicence = AgentProfile::acrossAgencies()->create(['agency_id' => $agency->id, 'user_id' => $agentUser->id, 'slug' => 'sam']);

        $this->actingAs($principal)->get('/agency/help')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/agency/help')
            ->where('checks.has_service', false)->where('settings.active', false)->where('is_principal', true));

        $this->put('/agency/help/services', ['services' => [
            ['task' => 'host_open_home', 'price' => 220, 'includes' => 'Up to 45 minutes', 'active' => true],
            ['task' => 'negotiate', 'price' => null, 'includes' => '', 'active' => true],
        ]])->assertSessionHasErrors('services.1.price');
        $this->put('/agency/help/services', ['services' => [
            ['task' => 'host_open_home', 'price' => 220, 'includes' => 'Up to 45 minutes', 'active' => true],
            ['task' => 'price_review', 'price' => 180.5, 'includes' => null, 'active' => false],
        ]])->assertSessionHas('status');
        $this->assertSame(22000, AgencyService::query()->where('task_type', 'host_open_home')->value('price_cents'));
        $this->assertFalse(AgencyService::query()->where('task_type', 'price_review')->value('active'));

        $settings = ['suburb_ids' => [$this->seaview->id], 'availability' => ['mon' => ['08:00', '17:00'], 'sat' => ['09:00', '13:00']], 'blocked_dates' => ['2026-12-25'], 'active' => true];
        $this->put('/agency/help/settings', $settings)->assertSessionHasErrors('active');
        $this->put('/agency/help/settings', [...$settings, 'availability' => ['mon' => ['17:00', '08:00']], 'active' => false])->assertSessionHasErrors('availability.mon');

        $this->actingAs($admin)->post('/agency/help/terms', ['accept' => true])->assertForbidden();
        $this->actingAs($principal)->post('/agency/help/terms', ['accept' => true])->assertSessionHas('status');
        $this->put('/agency/help/settings', $settings)->assertSessionHas('status');
        $m = AgencyMarketplace::query()->sole();
        $this->assertTrue($m->active);
        $this->assertSame(['09:00', '13:00'], $m->availability['sat']);
        $this->assertNull($m->availability['sun']);

        $this->put("/agency/help/agents/{$noLicence->id}", ['marketplace' => true])->assertSessionHasErrors('marketplace');
        $noLicence->forceFill(['licence_number' => '123456', 'licence_state' => 'VIC'])->save();
        $this->put("/agency/help/agents/{$noLicence->id}", ['marketplace' => true])->assertSessionHas('status');

        $this->actingAs($agentUser)->put('/agency/help/services', ['services' => []])->assertForbidden();
    }

    public function test_only_ready_agencies_that_cover_the_suburb_are_eligible(): void
    {
        [$ready] = $this->helpAgency($this->seaview, name: 'Ready Realty');
        [$radius] = $this->helpAgency($this->hillcrest, name: 'Radius Realty', radius: 10);
        [$notVerified] = $this->helpAgency($this->seaview, name: 'Unverified Realty');
        $notVerified->forceFill(['licence_verified_at' => null])->save();
        [$lapsed] = $this->helpAgency($this->seaview, name: 'Lapsed Realty');
        AgencySubscription::query()->where('agency_id', $lapsed->id)->update(['status' => 'canceled']);
        [$noAgent] = $this->helpAgency($this->seaview, name: 'No Agent Realty');
        AgentProfile::acrossAgencies()->where('agency_id', $noAgent->id)->update(['marketplace' => false]);
        [$paused] = $this->helpAgency($this->seaview, name: 'Paused Realty');
        AgencyMarketplace::query()->where('agency_id', $paused->id)->update(['active' => false]);
        $far = Suburb::factory()->create(['name' => 'Faraway', 'postcode' => '3500', 'state' => 'VIC', 'latitude' => '-36.0000000', 'longitude' => '143.0000000']);
        $this->helpAgency($far, name: 'Far Realty');

        $directory = app(MarketplaceDirectory::class);
        $ids = $directory->eligible($this->seaview, 'host_open_home')->pluck('agency_id')->all();
        $this->assertEqualsCanonicalizing([$ready->id, $radius->id], $ids);
        $this->assertSame([], $directory->eligible($this->seaview, 'paperwork')->all(), 'nobody offers it');

        // Unlicensed work (signboards) doesn't need a licensed agent.
        AgencyService::query()->create(['agency_id' => $noAgent->id, 'task_type' => 'signboard', 'price_cents' => 9900]);
        $this->assertContains($noAgent->id, $directory->eligible($this->seaview, 'signboard')->pluck('agency_id')->all());
    }

    public function test_the_public_profile_shows_prices_and_licences_on_soldlys_storefront(): void
    {
        [$agency] = $this->helpAgency($this->seaview, name: 'Harbour Realty');
        $this->get('http://homes.soldly.test/local-agents/'.$agency->slug)->assertInertia(fn (AssertableInertia $p) => $p
            ->component('storefront/local-agency')
            ->where('agency.name', 'Harbour Realty')
            ->where('agency.rating', null)
            ->where('agency.reviews', 0)
            ->where('agency.new', true)
            ->has('agency.agents', 1)
            ->where('agency.prices.0.label', 'Price review')
            ->where('agency.prices.0.price', '$180')
            ->where('area.suburbs', ['Seaview']));

        AgencyMarketplace::query()->update(['active' => false]);
        $this->get('http://homes.soldly.test/local-agents/'.$agency->slug)->assertNotFound();
    }
}
