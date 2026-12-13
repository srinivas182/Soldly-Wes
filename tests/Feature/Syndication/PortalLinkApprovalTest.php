<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Notifications\SoldlyLinkDecided;
use App\Domain\Syndication\Notifications\SoldlyLinkRequested;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Domain\Syndication\SoldlyRoute;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 32.2: listing through Soldly's portal accounts needs the Soldly team's approval. */
class PortalLinkApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Agency $house;

    private User $principal;

    private User $agent;

    private User $admin;

    private Portal $rea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PortalSeeder::class);
        Http::fake();
        Notification::fake();
        $this->house = Agency::factory()->create(['name' => 'Partner Realty']);
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'syndication.house_agency_id' => (string) $this->house->id, 'soldly.support_email' => 'team@soldly.test']);
        $this->rea = Portal::query()->where('key', 'rea')->firstOrFail();
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->house->id, 'portal_id' => $this->rea->id, 'portal_agency_id' => 'SOLD01', 'status' => 'connected']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_number' => '10012345', 'licence_state' => 'NSW', 'licence_verified_at' => null]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Alex Agent']);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $this->agent->id, 'slug' => 'alex']);
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
    }

    public function test_asking_waits_for_approval_and_tells_the_team(): void
    {
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'soldly'])->assertSessionHas('status', fn (string $s) => str_contains($s, "We'll check your agency"));
        $this->assertFalse(SoldlyRoute::uses($this->agency->id, $this->rea));
        Notification::assertSentTo(new AnonymousNotifiable, SoldlyLinkRequested::class);
        $this->actingAs($this->principal)->get('/agency/portals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('portals', fn ($rows) => collect($rows)->firstWhere('key', 'rea')['soldly_state'] === 'requested'));
        $this->actingAs($this->admin)->get('/admin/portal-links')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/portal-links')->where('links.0.state', 'requested')->where('links.0.licence_verified', false)->where('links.0.missing_ids', 1));
    }

    public function test_approval_needs_a_checked_licence_then_moves_listings_with_agent_ids(): void
    {
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'soldly']);
        $this->actingAs($this->admin)->post("/admin/portal-links/{$this->agency->id}/rea/approve")->assertSessionHasErrors(['agency']);

        $this->agency->forceFill(['licence_verified_at' => now()])->save();
        $this->actingAs($this->admin)->post("/admin/portal-links/{$this->agency->id}/rea/approve", ['agents' => [$this->agent->id => 'REA-AG-7']])->assertSessionHasNoErrors();
        $this->assertTrue(SoldlyRoute::uses($this->agency->id, $this->rea));
        Notification::assertSentTo($this->principal, SoldlyLinkDecided::class, fn (SoldlyLinkDecided $n) => $n->decision === 'approved');

        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->agent->id, 'status' => ListingStatus::Active,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '4', 'street_name' => 'Pine Lane', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
        ]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);
        $xml = app(ReaxmlExporter::class)->document([$listing], 'SOLD01', $this->house->id);
        $this->assertStringContainsString('<agentID>REA-AG-7</agentID>', $xml);

        // Switching back and forth needs no new approval.
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'own']);
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'soldly']);
        $this->assertTrue(SoldlyRoute::uses($this->agency->id, $this->rea));
    }

    public function test_declining_and_pausing_tell_the_agency_why(): void
    {
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'soldly']);
        $this->actingAs($this->admin)->post("/admin/portal-links/{$this->agency->id}/rea/decline", ['reason' => ''])->assertSessionHasErrors(['reason']);
        $this->actingAs($this->admin)->post("/admin/portal-links/{$this->agency->id}/rea/decline", ['reason' => 'Licence expired'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->principal, SoldlyLinkDecided::class, fn (SoldlyLinkDecided $n) => $n->decision === 'declined' && $n->reason === 'Licence expired');

        $this->agency->forceFill(['licence_verified_at' => now()])->save();
        app(SoldlyRoute::class)->approve($this->agency, $this->rea, $this->admin);
        $this->actingAs($this->admin)->post("/admin/portal-links/{$this->agency->id}/rea/suspend", ['reason' => 'Complaint under review']);
        $this->assertFalse(SoldlyRoute::uses($this->agency->id, $this->rea));
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'soldly'])->assertSessionHasErrors(['via']);
    }

    public function test_agencies_already_through_soldly_keep_going_and_only_super_admins_manage(): void
    {
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'portal_id' => $this->rea->id, 'status' => 'connected', 'settings' => ['via' => 'soldly']]);
        $this->assertTrue(SoldlyRoute::uses($this->agency->id, $this->rea));
        $this->actingAs(User::factory()->support()->withTwoFactor()->create())->get('/admin/portal-links')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/portal-links')->assertInertia(fn (AssertableInertia $page) => $page->where('links.0.state', 'approved'));
    }
}
