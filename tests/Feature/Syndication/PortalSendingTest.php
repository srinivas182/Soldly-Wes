<?php

namespace Tests\Feature\Syndication;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Notifications\ListingEnquiryReceived;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Domain\Syndication\Connectors\ReaxmlFtpConnector;
use App\Domain\Syndication\Consumers\SyndicationConsumer;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Notifications\PortalRequested;
use App\Domain\Syndication\Notifications\PortalSendFailed;
use App\Domain\Syndication\PortalAccounts;
use App\Domain\Syndication\PortalStatus;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PortalSendingTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test',
            'syndication.rea.client_id' => 'soldly', 'syndication.rea.client_secret' => 'secret',
            'syndication.domain.client_id' => 'soldly', 'syndication.domain.client_secret' => 'secret', 'syndication.domain.webhook_token' => 'hook-token-123',
        ]);
        Http::preventStrayRequests();
        Notification::fake();
        $this->seed(PortalSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    private function listing(array $attributes = []): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'category' => PropertyCategory::Residential, 'property_type' => 'house',
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'headline' => 'Sunny home', 'description' => 'Three bedrooms close to the beach, with a north-facing deck.', 'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, ...$attributes,
        ]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    private function connect(string $key, string $id = 'HARB01', array $settings = []): void
    {
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'portal_id' => Portal::query()->where('key', $key)->value('id'), 'portal_agency_id' => $id, 'status' => 'connected', 'settings' => $settings]);
    }

    private function state(Listing $listing, string $key): ListingPortalState
    {
        return ListingPortalState::query()->firstOrCreate(['listing_id' => $listing->id, 'portal_id' => Portal::query()->where('key', $key)->value('id')], ['status' => PortalListingStatus::Queued]);
    }

    public function test_the_directory_lists_more_than_sixty_destinations(): void
    {
        $this->assertSame(61, Portal::query()->count());
        $this->assertSame(10, Portal::query()->where('directory_status', 'ready')->count()); // Juwai since Sprint 13.5
        $this->assertSame(['rea', 'domain', 'allhomes', 'homely', 'view'], array_map(fn (Portal $p) => $p->key, app(PortalStatus::class)->defaults($this->listing())));
    }

    public function test_realestate_com_au_upload_then_report(): void
    {
        $this->connect('rea');
        $listing = $this->listing();
        Http::fake([
            'api.realestate.com.au/oauth/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'api.realestate.com.au/listing/v1/upload' => Http::response(['uploadId' => 'up-1'], 202),
            'api.realestate.com.au/listing/v1/upload/up-1' => Http::response(['progress' => 'COMPLETE', 'listings' => [
                ['uniqueId' => $listing->public_id, 'status' => 'ACCEPTED', 'url' => 'https://www.realestate.com.au/property-house-nsw-manly-1', 'listingId' => '1'],
            ]]),
        ]);

        $state = $this->state($listing, 'rea');
        (new SendToPortal($state->id))->handle(app(ConnectorRegistry::class), app(PortalChecks::class), app(PortalAccounts::class));
        $this->assertSame(PortalListingStatus::Sending, $state->refresh()->status);
        $this->assertSame('up-1', $state->report_ref);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/upload') && str_contains($r->body(), '<uniqueID>'.$listing->public_id.'</uniqueID>') && $r->hasHeader('Authorization', 'Bearer tok'));

        $this->artisan('soldly:portals:reports')->assertSuccessful();
        $state->refresh();
        $this->assertSame(PortalListingStatus::Live, $state->status);
        $this->assertSame('https://www.realestate.com.au/property-house-nsw-manly-1', $state->ad_url);
        $this->assertSame(['send', 'report'], DB::table('portal_deliveries')->orderBy('id')->pluck('action')->all());
    }

    public function test_domain_sends_hidden_details_hidden_and_reports_the_ad(): void
    {
        $this->connect('domain', '24680');
        $listing = $this->listing(['display_street_address' => false]);
        Http::fake([
            'auth.domain.com.au/*' => Http::response(['access_token' => 'dtok', 'expires_in' => 3600]),
            'api.domain.com.au/v1/listings/residential' => Http::response(['id' => 'report-9'], 202),
            'api.domain.com.au/v1/listings/processingReports/report-9' => Http::response(['status' => 'Processed', 'adId' => 2018123456]),
        ]);

        $state = $this->state($listing, 'domain');
        SendToPortal::dispatchSync($state->id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/listings/residential') && $r['agencyId'] === 24680 && $r['propertyDetails']['displayAddressType'] === 'suburbOnly' && $r['providerAdId'] === $listing->public_id);

        $this->artisan('soldly:portals:reports')->assertSuccessful();
        $this->assertSame('https://www.domain.com.au/2018123456', $state->refresh()->ad_url);
        $this->assertSame('2018123456', $state->external_id);

        // Withdrawn listings are taken off market by their Domain ad id.
        Http::fake(['auth.domain.com.au/*' => Http::response(['access_token' => 'dtok']), 'api.domain.com.au/v1/listings/2018123456/offmarket' => Http::response([], 200)]);
        $listing->forceFill(['status' => ListingStatus::Withdrawn])->saveQuietly();
        $state->forceFill(['status' => PortalListingStatus::Queued])->save();
        SendToPortal::dispatchSync($state->id);
        $this->assertSame(PortalListingStatus::Removed, $state->refresh()->status);
    }

    public function test_refusals_and_outages_are_explained(): void
    {
        $this->connect('domain', '24680');
        $listing = $this->listing();
        Http::fake([
            'auth.domain.com.au/*' => Http::response(['access_token' => 'dtok']),
            'api.domain.com.au/v1/listings/residential' => Http::sequence()->push(['errors' => ['suburb' => ['Suburb not recognised']]], 400)->push([], 503),
        ]);
        $state = $this->state($listing, 'domain');
        SendToPortal::dispatchSync($state->id);
        $this->assertSame(PortalListingStatus::Rejected, $state->refresh()->status);
        $this->assertSame('Domain said: Suburb not recognised', $state->last_error);

        // An outage is retried; after the last try the agency is told.
        $state->forceFill(['status' => PortalListingStatus::Queued])->save();
        $job = new SendToPortal($state->id);
        try {
            $job->handle(app(ConnectorRegistry::class), app(PortalChecks::class), app(PortalAccounts::class));
            $this->fail('An outage should be retried.');
        } catch (PortalUnavailable) {
            $this->assertSame(PortalListingStatus::Queued, $state->refresh()->status);
        }
        $job->failed(new PortalUnavailable('busy'));
        $this->assertSame(PortalListingStatus::Rejected, $state->refresh()->status);
        Notification::assertSentTo($this->principal, PortalSendFailed::class);
        $this->assertSame([60, 300, 900, 3600], $job->backoff());
    }

    public function test_ftp_portals_get_a_file_and_pull_portals_wait_for_collection(): void
    {
        $this->connect('homely', 'H-1', ['delivery' => 'ftp', 'ftp' => ['host' => 'ftp.homely.test', 'username' => 'harbour', 'password' => 'pw']]);
        $this->connect('view', 'V-1');
        $uploads = [];
        $ftp = app(ReaxmlFtpConnector::class);
        $ftp->useUploader(function (array $settings, string $name, string $xml) use (&$uploads): void {
            $uploads[] = [$settings['host'], $name, $xml];
        });
        $this->app->instance(ReaxmlFtpConnector::class, $ftp);
        $listing = $this->listing();

        SendToPortal::dispatchSync($this->state($listing, 'homely')->id);
        $this->assertSame('ftp.homely.test', $uploads[0][0]);
        $this->assertStringContainsString('<agentID>H-1</agentID>', $uploads[0][2]);
        $this->assertSame(PortalListingStatus::Live, $this->state($listing, 'homely')->status);

        SendToPortal::dispatchSync($this->state($listing, 'view')->id);
        $this->assertSame(PortalListingStatus::Queued, $this->state($listing, 'view')->refresh()->status);
    }

    public function test_listings_wait_without_a_connection_or_portal_access(): void
    {
        config(['syndication.rea.client_id' => null]);
        $listing = $this->listing();
        $state = $this->state($listing, 'rea');
        SendToPortal::dispatchSync($state->id);
        $this->assertSame(PortalListingStatus::Queued, $state->refresh()->status);
        $this->assertSame('not_connected', $state->problems[0]['key'] ?? null);

        $this->connect('rea');
        SendToPortal::dispatchSync($state->id);
        $this->assertSame('Waiting for realestate.com.au access for SoldSolo.', $state->refresh()->last_error);
        Http::assertNothingSent();
    }

    public function test_changes_are_sent_straight_away(): void
    {
        $this->connect('rea');
        $listing = $this->listing();
        $state = $this->state($listing, 'rea');
        $state->forceFill(['status' => PortalListingStatus::Live])->save();
        Http::fake(['api.realestate.com.au/oauth/token' => Http::response(['access_token' => 'tok']), 'api.realestate.com.au/listing/v1/upload' => Http::response(['uploadId' => 'up-2'], 202)]);

        app(SyndicationConsumer::class)->handle(new OutboxEvent(['aggregate_type' => 'listing', 'aggregate_id' => $listing->id, 'type' => 'listing.updated']));
        $this->assertSame('up-2', $state->refresh()->report_ref);
    }

    public function test_enquiries_come_back_from_realestate_com_au_and_domain(): void
    {
        $listing = $this->listing();
        Http::fake([
            'api.realestate.com.au/oauth/token' => Http::response(['access_token' => 'tok']),
            'api.realestate.com.au/lead/v1/enquiries*' => Http::response(['enquiries' => [
                ['id' => 'L1', 'listingUniqueId' => $listing->public_id, 'name' => 'Bea', 'email' => 'bea@example.test', 'message' => 'Is it north facing?', 'createdAt' => now()->toIso8601String()],
                ['id' => 'L2', 'listingUniqueId' => 'not-ours', 'name' => 'X', 'email' => 'x@example.test'],
            ]]),
        ]);
        $this->artisan('soldly:portals:leads')->assertSuccessful();
        $this->artisan('soldly:portals:leads')->assertSuccessful(); // the same enquiry is never stored twice
        $this->assertSame(1, Enquiry::acrossAgencies()->where('source', 'realestate_com_au')->count());
        Notification::assertSentTo($this->principal, ListingEnquiryReceived::class);

        $this->postJson('/webhooks/portals/domain/wrong-token', ['id' => 'D1', 'email' => 'c@example.test'])->assertNotFound();
        $this->postJson('/webhooks/portals/domain/hook-token-123', ['id' => 'D1', 'providerAdId' => $listing->public_id, 'name' => 'Cy', 'email' => 'cy@example.test', 'message' => 'Inspection?'])->assertStatus(202);
        $this->assertSame('Cy', Enquiry::acrossAgencies()->where('source', 'domain')->sole()->name);
    }

    public function test_agencies_connect_portals_and_choose_defaults(): void
    {
        $this->actingAs($this->principal)->get('/agency/portals')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('portals')->has('portals', 58)->where('portals.0.key', 'socialrealestate')->where('portals.1.key', 'rea')->where('portals.0.connected', false)); // New Zealand portals are hidden for now

        $this->actingAs($this->principal)->put('/agency/portals/rea', ['portal_agency_id' => 'HARB01', 'default' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->put('/agency/portals/view', ['portal_agency_id' => 'V-9', 'default' => false])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->put('/agency/portals/openn', ['portal_agency_id' => 'O-1', 'default' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->put('/agency/portals/rea', ['portal_agency_id' => 'bad id!'])->assertSessionHasErrors('portal_agency_id');

        $openn = Portal::query()->where('key', 'openn')->sole();
        $openn->update(['directory_status' => 'ready']);
        $this->assertSame(['rea', 'domain', 'allhomes', 'homely', 'openn'], array_map(fn (Portal $p) => $p->key, app(PortalStatus::class)->defaults($this->listing())));

        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->where('portal_id', $openn->id)->sole();
        $this->assertNotNull($account->feed_token); // REAXML portals get a feed address
        $old = $account->feed_token;
        $this->actingAs($this->principal)->post('/agency/portals/openn/feed')->assertSessionHasNoErrors();
        $this->assertNotSame($old, $account->refresh()->feed_token);

        $this->actingAs($this->principal)->post('/agency/portal-requests', ['name' => 'Ozproperty', 'website' => 'https://ozproperty.test'])->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(PortalRequested::class);

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->put('/agency/portals/rea', ['portal_agency_id' => 'X'])->assertForbidden();
    }

    public function test_the_soldly_team_manages_the_directory(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get('/admin/portals')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/portal-directory')->has('portals', 61));
        $this->actingAs($admin)->post('/admin/portals', ['name' => 'Ozproperty', 'website' => 'https://ozproperty.test', 'group' => 'main', 'kinds' => ['residential'], 'ready' => true, 'default_on' => false, 'ftp_host' => 'ftp.ozproperty.test'])->assertSessionHasNoErrors();
        $portal = Portal::query()->where('key', 'ozproperty')->sole();
        $this->assertTrue($portal->isReady());
        $this->assertSame('ftp.ozproperty.test', $portal->settings['ftp']['host'] ?? null);

        $this->actingAs($admin)->put('/admin/portals/homesales', ['name' => 'Homesales.com.au', 'group' => 'main', 'kinds' => ['residential'], 'ready' => true, 'default_on' => true])->assertSessionHasNoErrors();
        $this->assertTrue(Portal::query()->where('key', 'homesales')->sole()->isReady());
        $this->actingAs($this->principal)->get('/admin/portals')->assertForbidden();
    }
}
