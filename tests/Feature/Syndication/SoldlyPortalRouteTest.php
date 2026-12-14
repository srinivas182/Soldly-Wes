<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Launches\PortalLaunch;
use App\Domain\Syndication\Launches\PortalLaunches;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\PortalAccounts;
use App\Domain\Syndication\PortalStatus;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Domain\Syndication\SoldlyRoute;
use App\Models\User;
use App\Support\Brand;
use Database\Seeders\AgencyPlanSeeder;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 31.1: listing on realestate.com.au and Domain through Soldly's accounts, and the launch fee. */
class SoldlyPortalRouteTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Agency $house;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PortalSeeder::class, AgencyPlanSeeder::class]);
        $this->house = Agency::factory()->create(['name' => 'Soldly Partner Realty']);
        config([
            'inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'syndication.house_agency_id' => (string) $this->house->id,
            'syndication.rea.client_id' => 'soldly', 'syndication.rea.client_secret' => 'secret',
            'services.stripe.secret' => 'sk_test_123',
        ]);
        Http::preventStrayRequests();
        Notification::fake();
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->house->id, 'portal_id' => $this->portal('rea')->id, 'portal_agency_id' => 'SOLD01', 'status' => 'connected']);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_number' => '10012345', 'licence_state' => 'NSW', 'stripe_customer_id' => 'cus_harbour', 'licence_verified_at' => now()]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
    }

    private function portal(string $key): Portal
    {
        return Portal::query()->where('key', $key)->firstOrFail();
    }

    private function listing(): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => $this->principal->id, 'status' => ListingStatus::Active,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '12', 'street_name' => 'Harbour St',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'headline' => 'Sunny home',
            'description' => 'Three bedrooms close to the beach, with a north-facing deck.', 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null,
        ]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    private function send(Listing $listing, string $key = 'rea'): ListingPortalState
    {
        $state = ListingPortalState::query()->firstOrCreate(['listing_id' => $listing->id, 'portal_id' => $this->portal($key)->id], ['status' => PortalListingStatus::Queued]);
        (new SendToPortal($state->id))->handle(app(ConnectorRegistry::class), app(PortalChecks::class), app(PortalAccounts::class));

        return $state->refresh();
    }

    private function fakeRea(): void
    {
        Http::fake([
            'api.realestate.com.au/oauth/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'api.realestate.com.au/listing/v1/upload' => Http::response(['uploadId' => 'up-1'], 202),
            'api.stripe.com/v1/invoiceitems' => Http::response(['id' => 'ii_1']),
        ]);
    }

    /** The agency asks, and the Soldly team approves (Sprint 32.2). */
    private function useSoldly(string $key = 'rea'): void
    {
        $this->actingAs($this->principal)->put("/agency/portals/{$key}/route", ['via' => 'soldly'])->assertSessionHasNoErrors()->assertRedirect();
        app(SoldlyRoute::class)->approve($this->agency, $this->portal($key), User::factory()->superAdmin()->create());
    }

    public function test_an_agency_lists_through_soldlys_account_with_its_own_details(): void
    {
        $this->fakeRea();
        $this->useSoldly();

        $state = $this->send($this->listing());

        $this->assertSame('soldly', $state->via);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/listing/v1/upload')
            && str_contains($r->body(), '<agentID>SOLD01</agentID>')
            && str_contains($r->body(), 'Listed by Pat Principal of Harbour Realty, licence 10012345 NSW')
            && str_contains($r->body(), 'through '.Brand::name().'.'));

        $this->actingAs($this->principal)->get('/agency/portals')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('portals', fn ($rows) => collect($rows)->firstWhere('key', 'rea')['via'] === 'soldly' && collect($rows)->firstWhere('key', 'domain')['soldly_route'] === true)
            ->where('launches.fee_cents', 9900));
    }

    public function test_the_launch_fee_is_charged_once_when_the_listing_first_goes_live(): void
    {
        $this->fakeRea();
        $this->useSoldly();
        $listing = $this->listing();
        $this->assertContains('soldly_launch', collect(app(PortalStatus::class)->for($listing))->pluck('problems')->flatten(1)->pluck('key')->all());

        $state = $this->send($listing);
        $this->assertSame(0, PortalLaunch::query()->count()); // sent, not live yet: nothing charged

        $state->forceFill(['status' => PortalListingStatus::Live])->save();
        $launch = PortalLaunch::query()->sole();
        $this->assertSame(PortalLaunch::CHARGED, $launch->status);
        $this->assertSame(10890, $launch->amount_cents);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/invoiceitems') && $r['customer'] === 'cus_harbour' && (int) $r['amount'] === 10890); // $99 fee + GST (Sprint 38.6)

        // Live again, or on Domain too: still one launch.
        $state->forceFill(['status' => PortalListingStatus::Queued])->save();
        $state->forceFill(['status' => PortalListingStatus::Live])->save();
        $this->assertSame(1, PortalLaunch::query()->count());
        $this->assertNotContains('soldly_launch', collect(app(PortalStatus::class)->for($listing))->pluck('problems')->flatten(1)->pluck('key')->all());
    }

    public function test_a_refused_listing_is_never_charged_and_plans_include_free_launches(): void
    {
        $this->fakeRea();
        $this->useSoldly();
        $plan = AgencyPlan::query()->where('slug', 'pro')->firstOrFail();
        $plan->forceFill(['free_launches' => 1])->save();
        AgencySubscription::query()->create(['agency_id' => $this->agency->id, 'agency_plan_id' => $plan->id, 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);

        $refused = $this->send($this->listing());
        $refused->forceFill(['status' => PortalListingStatus::Rejected])->save();
        $this->assertSame(0, PortalLaunch::query()->count());

        $first = $this->send($this->listing());
        $first->forceFill(['status' => PortalListingStatus::Live])->save();
        $second = $this->send($this->listing());
        $second->forceFill(['status' => PortalListingStatus::Live])->save();

        $this->assertSame([PortalLaunch::FREE, PortalLaunch::CHARGED], PortalLaunch::query()->orderBy('id')->pluck('status')->all());
        Http::assertSentCount(5); // token, three uploads, one invoice item
    }

    public function test_a_launch_waits_for_a_card_then_bills(): void
    {
        $this->fakeRea();
        $this->useSoldly();
        $this->agency->forceFill(['stripe_customer_id' => null])->save();
        $this->send($this->listing())->forceFill(['status' => PortalListingStatus::Live])->save();
        $this->assertSame(PortalLaunch::DUE, PortalLaunch::query()->sole()->status);

        $this->agency->forceFill(['stripe_customer_id' => 'cus_harbour'])->save();
        $this->assertSame(1, app(PortalLaunches::class)->billDue());
        $this->assertSame(PortalLaunch::CHARGED, PortalLaunch::query()->sole()->status);
    }

    public function test_switching_moves_live_listings_and_takes_the_old_ad_down(): void
    {
        $this->fakeRea();
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'portal_id' => $this->portal('rea')->id, 'portal_agency_id' => 'HARB01', 'status' => 'connected']);
        $listing = $this->listing();
        $state = $this->send($listing);
        $state->forceFill(['status' => PortalListingStatus::Live, 'external_id' => 'rea-1'])->save();
        $this->assertNull($state->via);
        $this->assertSame(0, PortalLaunch::query()->count()); // own account: no fee

        Http::fake([
            'api.realestate.com.au/listing/v1/upload/up-1' => Http::response(['progress' => 'COMPLETE', 'listings' => [
                ['uniqueId' => $listing->public_id, 'status' => 'ACCEPTED', 'url' => 'https://www.realestate.com.au/property-1', 'listingId' => '2'],
            ]]),
        ]);
        $this->useSoldly(); // queues the listing again under Soldly's account
        $state->refresh();
        $this->assertSame(['agency_id' => $this->agency->id, 'external_id' => 'rea-1'], $state->moved_from);

        $this->artisan('soldly:portals:reports')->assertSuccessful(); // the new ad is live
        $state->refresh();
        $this->assertSame(PortalListingStatus::Live, $state->status);
        $this->assertNull($state->moved_from);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/listing/v1/upload') && str_contains($r->body(), '<agentID>HARB01</agentID>') && str_contains($r->body(), 'status="withdrawn"'));
    }

    public function test_soldlys_account_must_be_ready_and_only_reaches_rea_and_domain(): void
    {
        $this->actingAs($this->principal)->put('/agency/portals/domain/route', ['via' => 'soldly'])->assertSessionHasErrors(['via']);
        $this->actingAs($this->principal)->put('/agency/portals/homely/route', ['via' => 'soldly'])->assertSessionHasErrors(['via']);
        $this->actingAs($this->principal)->put('/agency/portals/rea/route', ['via' => 'nope'])->assertSessionHasErrors(['via']);
    }

    public function test_admin_sets_the_launch_fee_and_free_launches(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($this->principal)->put('/admin/pricing/portal-launches', ['fee' => 10])->assertForbidden();
        $this->actingAs($admin)->put('/admin/pricing/portal-launches', ['fee' => 129])->assertRedirect();
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('portalLaunches.fee_cents', 12900));
    }
}
