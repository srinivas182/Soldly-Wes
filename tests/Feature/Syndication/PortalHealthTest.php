<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sre\SreEvents;
use App\Domain\Sre\SreMembership;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Notifications\PortalListingRefused;
use App\Domain\Syndication\PortalHealth;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 31.5: portal health, refusal alerts, stuck resends, and SRE changes coming back. */
class PortalHealthTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.support_email' => 'team@soldly.test']);
        Notification::fake();
        $this->seed(PortalSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    private function listing(): Listing
    {
        return Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->agent->id, 'status' => ListingStatus::Active,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '4', 'street_name' => 'Pine Lane',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'price_display' => 'Offers over $1.2m',
        ]);
    }

    private function state(Listing $listing, string $portal, PortalListingStatus $status, array $extra = []): ListingPortalState
    {
        return ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => Portal::query()->where('key', $portal)->value('id'), 'status' => $status, ...$extra]);
    }

    public function test_the_agency_sees_live_waiting_and_refused_with_a_fix(): void
    {
        $live = $this->listing();
        $this->state($live, 'rea', PortalListingStatus::Live);
        DB::table('portal_deliveries')->insert(['listing_id' => $live->id, 'portal_id' => Portal::query()->where('key', 'rea')->value('id'), 'action' => 'send', 'outcome' => 'live', 'created_at' => now()->subHour()]);
        $refused = $this->listing();
        $this->state($refused, 'rea', PortalListingStatus::Rejected, ['last_error' => 'Photos are too small.']);
        $stuck = $this->state($this->listing(), 'domain', PortalListingStatus::Queued);
        DB::table('listing_portal_states')->where('id', $stuck->id)->update(['updated_at' => now()->subHours(8)]);

        $this->actingAs($this->principal)->get('/agency/portal-health')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('portal-health')
            ->where('portals.0.key', 'rea')->where('portals.0.live', 1)->where('portals.0.refused', 1)->where('portals.0.health', 'attention')->whereNot('portals.0.last_good_at', null)
            ->where('portals.1.key', 'domain')->where('portals.1.stuck', 1)
            ->where('refused.0.reason', 'Photos are too small.')
            ->where('refused.0.fix_url', url("/agency/listings/{$refused->public_id}/edit")));
        $this->actingAs($this->agent)->get('/agency/portal-health')->assertForbidden();
    }

    public function test_a_refusal_alerts_the_agency_and_through_soldly_the_team_once_a_day(): void
    {
        $listing = $this->listing();
        $state = $this->state($listing, 'rea', PortalListingStatus::Sending, ['via' => 'soldly']);
        $state->forceFill(['status' => PortalListingStatus::Rejected, 'last_error' => 'Address not found.'])->save();

        Notification::assertSentTo([$this->principal, $this->agent], PortalListingRefused::class, fn (PortalListingRefused $n) => $n->reason === 'Address not found.');
        Notification::assertSentTo(new AnonymousNotifiable, PortalListingRefused::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'team@soldly.test');

        $state->forceFill(['status' => PortalListingStatus::Queued])->save();
        $state->forceFill(['status' => PortalListingStatus::Rejected])->save();
        Notification::assertSentToTimes($this->principal, PortalListingRefused::class, 1);
    }

    public function test_stuck_listings_are_sent_again_daily(): void
    {
        Bus::fake([SendToPortal::class]);
        $old = $this->state($this->listing(), 'rea', PortalListingStatus::Queued);
        $silent = $this->state($this->listing(), 'domain', PortalListingStatus::Sending);
        $fresh = $this->state($this->listing(), 'homely', PortalListingStatus::Queued);
        DB::table('listing_portal_states')->where('id', $old->id)->update(['updated_at' => now()->subHours(7)]);
        DB::table('listing_portal_states')->where('id', $silent->id)->update(['updated_at' => now()->subDays(2)]);

        $this->assertSame(2, app(PortalHealth::class)->resendStuck());
        Bus::assertDispatched(SendToPortal::class, 2);
        $this->assertSame(PortalListingStatus::Queued, $silent->refresh()->status);
        $this->assertSame(PortalListingStatus::Queued, $fresh->refresh()->status);
    }

    public function test_changes_made_on_sre_come_back_and_the_newest_wins(): void
    {
        $listing = $this->listing();
        SreMembership::query()->create(['agency_id' => $this->agency->id, 'account_id' => 'sre_1', 'paid' => true, 'plan_status' => 'active']);
        $events = app(SreEvents::class);

        $this->assertSame('older_than_soldly', $events->handle('evt_1', ['type' => 'listing.updated', 'data' => [
            'listing_id' => $listing->public_id, 'changed_at' => now()->subDay()->toIso8601String(), 'price_display' => 'Old price',
        ]]));
        $this->assertSame('Offers over $1.2m', $listing->refresh()->price_display);

        $this->travel(1)->minutes();
        $this->assertSame('updated', $events->handle('evt_2', ['type' => 'listing.updated', 'data' => [
            'listing_id' => $listing->public_id, 'changed_at' => now()->toIso8601String(), 'price_display' => 'Sold', 'status' => 'sold', 'sold_price' => 1310000,
        ]]));
        $listing->refresh();
        $this->assertSame(ListingStatus::Sold, $listing->status);
        $this->assertSame(1310000, $listing->sold_price);
        $this->assertDatabaseHas('audit_logs', ['event' => 'listing.changed_on_sre']);
        $this->assertSame('duplicate', $events->handle('evt_2', ['type' => 'listing.updated', 'data' => []]));
    }

    public function test_the_team_sees_soldlys_own_accounts(): void
    {
        $house = Agency::factory()->create(['name' => 'Partner Realty']);
        config(['syndication.house_agency_id' => (string) $house->id]);
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $house->id, 'portal_id' => Portal::query()->where('key', 'rea')->value('id'), 'portal_agency_id' => 'SOLD01', 'status' => 'connected', 'last_error' => 'Token expired.']);
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)->get('/admin/portal-health')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('area', 'admin')->where('soldly.0.portal', 'realestate.com.au')->where('soldly.0.last_error', 'Token expired.')->where('soldly.1.connected', false));
    }
}
