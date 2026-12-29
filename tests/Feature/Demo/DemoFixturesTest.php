<?php

namespace Tests\Feature\Demo;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Demo\DemoFixtures;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Leads\Models\PipelineView;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\SellerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sprint 48.28 (Parul's round 3): every test in the end-to-end guide can run on the shared demo. */
class DemoFixturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_agency_set_up_is_put_back_and_running_again_changes_nothing(): void
    {
        $this->seed(SellerPackageSeeder::class);
        $agency = Agency::factory()->create(['email' => 'hello@northbank.soldly.test', 'private_selling_enabled' => false]);
        $suburb = Suburb::factory()->create();
        Office::query()->create(['agency_id' => $agency->id, 'name' => 'Northbank', 'street_address' => '1 River Street', 'suburb_id' => $suburb->id, 'is_head_office' => true]);
        $storefront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Northbank Property Private Sale', 'slug' => 'northbank', 'primary_color' => '#1E3A5F']);
        $jess = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        $tom = User::factory()->memberOf($agency, AgencyRole::Assistant)->create();
        foreach ([$jess, $tom] as $u) {
            AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $u->id, 'slug' => Str::slug($u->name).'-'.$u->id]);
        }
        $crm = CrmConnection::query()->create(['agency_id' => $agency->id, 'uuid' => (string) Str::uuid(), 'crm' => 'vaultre', 'status' => 'live', 'credentials' => ['token' => 'demo-sandbox']]);

        $done = app(DemoFixtures::class)->ensure($agency);

        $this->assertNotEmpty($done);
        // Sprint 69.4: agencies don't sell private-sale packages, so the demo agency's stay off.
        $this->assertFalse($agency->fresh()->private_selling_enabled);
        $this->assertFalse(SellerPackage::query()->where('storefront_id', $storefront->id)->exists());
        $this->assertTrue($storefront->fresh()->paymentAccount->charges_enabled);
        $this->assertSame('active', $crm->fresh()->status, '"live" was never a status the CRM sync ran for.');
        $this->assertTrue((bool) AgentProfile::query()->withoutGlobalScopes()->where('user_id', $jess->id)->value('show_on_storefront'));
        $this->assertFalse((bool) AgentProfile::query()->withoutGlobalScopes()->where('user_id', $tom->id)->value('show_on_storefront'), 'Assistants are not on Our team.');
        $market = AgencyMarketplace::query()->where('agency_id', $agency->id)->firstOrFail();
        $this->assertTrue($market->active);
        $this->assertNotNull($market->full_service_terms);
        $this->assertTrue(AgencyService::query()->where('agency_id', $agency->id)->where('task_type', 'negotiate')->where('active', true)->exists());

        $this->assertTrue(PipelineView::query()->where('agency_id', $agency->id)->whereNull('user_id')->where('name', 'Team overdue')->exists());
        $this->assertSame('classic', $storefront->fresh()?->look(), 'Sprint 51.9: the demo site uses a template, so listings show its design.');

        $this->assertSame([], app(DemoFixtures::class)->ensure($agency), 'Safe to run on every deploy.');
    }

    public function test_an_agency_that_chose_its_team_keeps_its_choice(): void
    {
        $agency = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'X', 'slug' => 'x-agency', 'primary_color' => '#000000', 'team_saved_at' => now()]);
        $jess = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'user_id' => $jess->id, 'slug' => 'jess-'.$jess->id]);

        app(DemoFixtures::class)->ensure($agency);

        $this->assertFalse((bool) AgentProfile::query()->withoutGlobalScopes()->where('user_id', $jess->id)->value('show_on_storefront'));
    }

    /** QA round 4: a shrunken full-service radius, an unchecked licence and an expired CRM undo window are put back. */
    public function test_full_service_reach_and_the_crm_undo_window_are_put_back(): void
    {
        $agency = Agency::factory()->create(['licence_verified_at' => null]);
        $suburb = Suburb::factory()->create();
        Office::query()->create(['agency_id' => $agency->id, 'name' => 'Northbank', 'street_address' => '1 River Street', 'suburb_id' => $suburb->id, 'is_head_office' => true]);
        AgencyMarketplace::query()->create(['agency_id' => $agency->id, 'base_suburb_id' => $suburb->id, 'radius_km' => 10, 'active' => true,
            'terms_accepted_at' => now(), 'full_service_terms' => DemoFixtures::TERMS]);
        $crm = CrmConnection::query()->create(['agency_id' => $agency->id, 'uuid' => (string) Str::uuid(), 'crm' => 'vaultre', 'status' => 'active',
            'credentials' => ['token' => 'demo-sandbox'], 'first_sync_at' => now()->subDays(6)]);

        app(DemoFixtures::class)->ensure($agency);

        $this->assertSame(DemoFixtures::RADIUS_KM, (int) AgencyMarketplace::query()->where('agency_id', $agency->id)->value('radius_km'));
        $this->assertNotNull($agency->fresh()->licence_verified_at);
        $this->assertTrue($crm->fresh()->undo_until->isAfter(now()->addDays(6)), 'Undo is on offer in the demo.');
    }
}
