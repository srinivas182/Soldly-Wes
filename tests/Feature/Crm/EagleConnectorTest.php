<?php

namespace Tests\Feature\Crm;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\EagleConnector;
use App\Domain\Crm\Models\CrmConnection;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Connectors\ListingLoopConnector;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 14.3: MRI Eagle's Partner API (GraphQL), from its published documentation. */
class EagleConnectorTest extends TestCase
{
    use RefreshDatabase;

    private CrmConnection $c;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.eagle.url' => 'https://eagle.test', 'crm.eagle.client_id' => 'soldly', 'crm.eagle.client_secret' => 'shh', 'inertia.ssr.enabled' => false]);
        Cache::flush();
        Http::preventStrayRequests();
        $this->c = CrmConnection::query()->create(['agency_id' => Agency::factory()->create()->id, 'crm' => 'eagle', 'status' => 'active', 'credentials' => ['account_id' => 'A42']]);
    }

    public function test_it_waits_for_the_partner_agreement_and_names_what_eagle_hasnt_linked(): void
    {
        config(['crm.eagle.client_id' => null]);
        $this->assertFalse((new EagleConnector)->available());
        $this->assertInstanceOf(EagleConnector::class, app(CrmConnectors::class)->for('eagle'));
        config(['crm.eagle.client_id' => 'soldly']);

        Http::fake([
            'eagle.test/api/v3/partner_graphql/token' => Http::response(['data' => ['token' => 'jwt-1', 'expires_at' => 1]]),
            'eagle.test/api/v3/partner_graphql' => Http::response(['data' => null, 'errors' => [['message' => 'Not authorized for contacts:read']]]),
        ]);
        try {
            (new EagleConnector)->check($this->c);
            $this->fail('Expected a refusal');
        } catch (CrmRejected $e) {
            $this->assertSame('Eagle hasn’t linked this account to SoldSolo yet, or SoldSolo can’t see contacts. Ask Eagle support to link it.', $e->getMessage());
        }
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/token') && $r->hasHeader('Authorization', 'Basic '.base64_encode('soldly:shh')));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/partner_graphql') && $r['variables']['accountId'] === 'A42' && $r->hasHeader('Authorization', 'Bearer jwt-1'));
    }

    public function test_it_pages_through_contacts_and_keeps_only_what_changed(): void
    {
        $pages = 0;
        Http::fake([
            'eagle.test/api/v3/partner_graphql/token' => Http::response(['data' => ['token' => 'jwt-1']]),
            'eagle.test/api/v3/partner_graphql' => function (Request $r) use (&$pages) {
                $pages++;

                return $r['variables']['after'] === null
                    ? Http::response(['data' => ['contacts' => ['nodes' => [
                        ['id' => '1', 'firstName' => 'Bea', 'lastName' => 'Lee', 'emails' => [['email' => 'second@x.test', 'position' => 2], ['email' => 'Bea@Buyer.test', 'position' => 1]], 'mobilePhone' => '0412 000 111', 'doNotContact' => false, 'unsubscribedFromAll' => true, 'updatedAt' => '2026-12-10T01:00:00Z'],
                        ['id' => '2', 'firstName' => 'Old', 'lastName' => 'Record', 'emails' => [], 'updatedAt' => '2026-11-01T00:00:00Z'],
                    ], 'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'CUR2']]]])
                    : Http::response(['data' => ['contacts' => ['nodes' => [['id' => '3', 'firstName' => 'Cal', 'lastName' => 'Ng', 'emails' => [], 'updatedAt' => '2026-12-10T02:00:00Z']], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => 'CUR3']]]]);
            },
        ]);
        $eagle = app(CrmConnectors::class)->for('eagle');
        $first = $eagle->changes($this->c, 'contact', '2026-12-01T00:00:00Z', 1);
        $this->assertTrue($first['more']);
        $this->assertSame([['1', ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'mobile' => '+61412000111', 'kind' => 'buyer', 'opted_out' => true]]], array_map(fn ($r) => [$r->remoteId, $r->values], $first['records']));
        $second = app(CrmConnectors::class)->for('eagle')->changes($this->c, 'contact', '2026-12-01T00:00:00Z', 2);
        $this->assertSame(['3'], array_map(fn ($r) => $r->remoteId, $second['records']));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/partner_graphql') && ($r['variables']['after'] ?? null) === 'CUR2');
        $this->assertSame(1, Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/token'))->count()); // token kept
    }

    public function test_it_writes_contacts_and_listings_and_reports_eagles_errors(): void
    {
        Http::fake([
            'eagle.test/api/v3/partner_graphql/token' => Http::response(['data' => ['token' => 'jwt-1']]),
            'eagle.test/api/v3/partner_graphql' => Http::sequence()
                ->push(['data' => ['createContact' => ['contact' => ['id' => '77'], 'errors' => []]]])
                ->push(['data' => ['updateProperty' => ['property' => null, 'errors' => ['Postcode not found']]]]),
        ]);
        $eagle = new EagleConnector;
        $this->assertSame('77', $eagle->save($this->c, 'contact', null, ['name' => 'Bea Lee', 'email' => 'bea@buyer.test', 'mobile' => '+61412000111', 'opted_out' => false]));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/partner_graphql') && str_contains((string) $r['query'], 'createContact') && $r['variables']['input']['accountId'] === 'A42'
            && $r['variables']['input']['attributes']['phoneNumbers'] === [['phoneNumber' => '+61412000111', 'numberType' => 'MOBILE']]);
        try {
            $eagle->save($this->c, 'listing', '9', ['postcode' => '0000']);
            $this->fail('Expected a refusal');
        } catch (CrmRejected $e) {
            $this->assertSame('Eagle refused it: Postcode not found', $e->getMessage());
        }
        $this->expectException(CrmRejected::class);
        $eagle->save($this->c, 'note', null, ['body' => 'x']);
    }

    public function test_the_agency_chooses_whether_eagle_or_soldly_sends_listing_loop(): void
    {
        $this->seed(PortalSeeder::class);
        $agency = Agency::query()->findOrFail($this->c->agency_id);
        $principal = User::factory()->memberOf($agency, AgencyRole::Principal)->create();
        AgencyPortalAccount::query()->withoutGlobalScopes()->create(['agency_id' => $agency->id, 'portal_id' => Portal::query()->where('key', 'listingloop')->value('id'), 'portal_agency_id' => 'LL1', 'status' => 'connected']);
        $this->assertFalse(ListingLoopConnector::eagleSends($agency->id));

        $this->actingAs($principal)->get('/agency/crm')->assertInertia(fn ($page) => $page->where('connections.0.listing_loop', 'unset'));
        $this->put("/agency/crm/{$this->c->id}/directions", ['directions' => ['listing_loop' => 'eagle']])->assertSessionHasNoErrors();
        $this->assertTrue(ListingLoopConnector::eagleSends($agency->id));
        config(['syndication.listing_loop.api_key' => 'll-key']);
        $listing = Listing::factory()->create(['agency_id' => $agency->id, 'status' => ListingStatus::OffMarket]);
        $portal = Portal::query()->where('key', 'listingloop')->firstOrFail();
        $state = ListingPortalState::query()->create(['listing_id' => $listing->id, 'portal_id' => $portal->id, 'status' => PortalListingStatus::Queued]);
        $result = app(ListingLoopConnector::class)->send($listing, $portal, AgencyPortalAccount::query()->withoutGlobalScopes()->firstOrFail(), $state);
        $this->assertSame(PortalListingStatus::Removed, $result->status);
        Http::assertNothingSent(); // Eagle sends it, so SoldSolo doesn't
        $this->put("/agency/crm/{$this->c->id}/directions", ['directions' => ['listing_loop' => 'soldly']]);
        $this->assertFalse(ListingLoopConnector::eagleSends($agency->id));
    }
}
