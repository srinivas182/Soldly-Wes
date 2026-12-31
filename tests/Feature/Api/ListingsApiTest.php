<?php

namespace Tests\Feature\Api;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiClients;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ListingsApiTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Http::preventStrayRequests();
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = [], ?Agency $agency = null): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => ($agency ?? $this->agency)->id, 'seller_id' => null, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
            'price_mode' => 'exact', 'price_min' => 1500000, 'price_max' => null, ...$attributes,
        ]);
        ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => MediaType::Photo, 'path' => 'p.jpg', 'variant_paths' => ['large' => 'p-l.jpg', 'medium' => 'p-m.jpg'], 'position' => 1, 'is_hero' => true, 'checks' => []]);

        return $listing;
    }

    /**
     * @param  list<string>  $scopes
     * @return array{client: ApiClient, token: string}
     */
    private function partner(array $scopes = ['listings:read', 'listings:changes'], ?int $portalId = null): array
    {
        ['client' => $client, 'secret' => $secret] = app(ApiClients::class)->create($this->agency, 'Coastal Homes', $scopes, $this->principal, $portalId);
        $response = $this->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->client_id, 'client_secret' => $secret])->assertOk();

        return ['client' => $client, 'token' => (string) $response->json('access_token')];
    }

    public function test_client_credentials_issue_a_one_hour_token_and_wrong_secrets_are_refused(): void
    {
        ['client' => $client, 'secret' => $secret] = app(ApiClients::class)->create($this->agency, 'Coastal Homes', ['listings:read'], $this->principal);

        $this->withHeader('Authorization', 'Basic '.base64_encode($client->client_id.':'.$secret))
            ->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials'])
            ->assertOk()->assertJsonPath('token_type', 'Bearer')->assertJsonPath('expires_in', 3600)->assertJsonPath('scope', 'listings:read');

        $this->flushHeaders();
        $this->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->client_id, 'client_secret' => 'wrong'])->assertStatus(401);
        $this->postJson('/api/v1/oauth/token', ['grant_type' => 'password'])->assertStatus(400);
        $this->assertSame(1, DB::table('api_tokens')->where('api_client_id', $client->id)->count());
    }

    public function test_partners_see_only_what_buyers_see_from_their_own_agency(): void
    {
        $mine = $this->listing(['display_street_address' => false, 'seller_id' => User::factory()->create(['phone' => '0400111222'])->id]);
        $this->listing(['status' => ListingStatus::Draft, 'listed_at' => null]);
        $other = $this->listing([], Agency::factory()->create());
        ['token' => $token] = $this->partner();

        $response = $this->withToken($token)->getJson('/api/v1/listings')->assertOk();
        $this->assertSame([$mine->public_id], array_column((array) $response->json('data'), 'id'));
        $body = (array) $response->json('data.0');
        $this->assertNull($body['address']['street_number']);
        $this->assertNull($body['address']['latitude']);
        $this->assertSame('Manly', $body['address']['suburb']);
        $this->assertStringContainsString('://harbour.stores.soldly.test/property/', $body['url']);
        $this->assertStringContainsString('://harbour.stores.soldly.test/listing-photos/', $body['photos'][0]['url']);
        $this->assertStringNotContainsString('0400111222', (string) $response->getContent());
        $this->assertArrayNotHasKey('seller', $body);

        $this->withToken($token)->getJson('/api/v1/listings/'.$other->public_id)->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/listings/'.$mine->public_id)->assertOk()->assertJsonPath('data.id', $mine->public_id);
    }

    public function test_features_come_with_their_words_and_socialrealestate_ai_headings_sprint_71_1(): void
    {
        $listing = $this->listing(['features' => ['dishwasher', 'step_free_entry', 'cafes'], 'accessibility_details' => 'Doorways 900 mm']);
        ['token' => $token] = $this->partner();

        $data = $this->withToken($token)->getJson('/api/v1/listings/'.$listing->public_id)->assertOk()->json('data');
        $this->assertSame(['dishwasher', 'step_free_entry', 'cafes'], $data['features']);
        $this->assertSame(['code' => 'step_free_entry', 'label' => 'Step-free entry', 'group' => 'accessibility', 'group_label' => 'Accessibility'], $data['feature_details'][1]);
        $this->assertSame('Nearby', $data['feature_details'][2]['group_label']);
        $this->assertSame('Doorways 900 mm', $data['accessibility_details']);
    }

    public function test_listings_page_with_a_cursor(): void
    {
        foreach (range(1, 3) as $i) {
            $this->listing();
        }
        ['token' => $token] = $this->partner();

        $first = $this->withToken($token)->getJson('/api/v1/listings?limit=2')->assertOk();
        $this->assertCount(2, (array) $first->json('data'));
        $cursor = (string) $first->json('next_cursor');
        $second = $this->withToken($token)->getJson('/api/v1/listings?limit=2&cursor='.$cursor)->assertOk();
        $this->assertCount(1, (array) $second->json('data'));
        $this->assertNull($second->json('next_cursor'));
    }

    public function test_withdrawn_listings_return_410_and_sold_prices_need_consent_and_scope(): void
    {
        $listing = $this->listing();
        $listing->moveTo(ListingStatus::Withdrawn);
        $sold = $this->listing(['status' => ListingStatus::Sold, 'sold_price' => 1_610_000, 'sold_price_disclosed' => true, 'sold_at' => now()]);
        $hidden = $this->listing(['status' => ListingStatus::Sold, 'sold_price' => 1_400_000, 'sold_price_disclosed' => false, 'sold_at' => now()]);

        ['token' => $basic] = $this->partner();
        $this->withToken($basic)->getJson('/api/v1/listings/'.$listing->public_id)->assertStatus(410)->assertJsonPath('data.status', 'withdrawn')->assertJsonMissingPath('data.headline');
        $this->withToken($basic)->getJson('/api/v1/listings/'.$sold->public_id)->assertOk()->assertJsonPath('data.price.sold_price', null);

        ['token' => $full] = $this->partner(['listings:read', 'listings:sold']);
        $this->withToken($full)->getJson('/api/v1/listings/'.$sold->public_id)->assertJsonPath('data.price.sold_price', 1610000);
        $this->withToken($full)->getJson('/api/v1/listings/'.$hidden->public_id)->assertJsonPath('data.price.sold_price', null);
    }

    public function test_tokens_scopes_switching_off_and_rate_limit(): void
    {
        ['client' => $client, 'token' => $token] = $this->partner(['listings:read']);
        $this->getJson('/api/v1/listings')->assertStatus(401)->assertHeader('WWW-Authenticate', 'Bearer');
        $this->withToken('nope')->getJson('/api/v1/listings')->assertStatus(401);
        $this->withToken($token)->getJson('/api/v1/changes')->assertStatus(403)->assertJsonPath('error', 'insufficient_scope');

        $this->travel(61)->minutes();
        $this->withToken($token)->getJson('/api/v1/listings')->assertStatus(401);
        $this->travelBack();

        ['token' => $fresh] = $this->partner(['listings:read']);
        $this->withToken($fresh)->getJson('/api/v1/listings')->assertOk()->assertHeader('X-RateLimit-Limit', '120');
        app(ApiClients::class)->setStatus(ApiClient::query()->where('name', 'Coastal Homes')->latest('id')->firstOrFail(), false, $this->principal);
        $this->withToken($fresh)->getJson('/api/v1/listings')->assertStatus(401);

        ['client' => $busy, 'token' => $busyToken] = $this->partner(['listings:read']);
        foreach (range(1, 120) as $i) {
            RateLimiter::hit('api-client:'.$busy->id, 60);
        }
        $this->withToken($busyToken)->getJson('/api/v1/listings')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame(1, DB::table('api_request_logs')->where('api_client_id', $client->id)->where('status', 403)->count());
    }

    public function test_change_feed_maps_listing_events_and_skips_private_ones(): void
    {
        ['token' => $token] = $this->partner();
        $start = (int) DB::table('outbox_events')->max('id');

        $listing = $this->listing(['status' => ListingStatus::PendingApproval, 'listed_at' => null]);
        $listing->moveTo(ListingStatus::Active);
        $listing->forceFill(['headline' => 'New headline'])->save();
        $listing->moveTo(ListingStatus::UnderOffer);
        $listing->moveTo(ListingStatus::Sold);
        $this->listing([], Agency::factory()->create()); // another agency's listing never appears

        $response = $this->withToken($token)->getJson('/api/v1/changes?since='.$start)->assertOk();
        $types = array_column((array) $response->json('data'), 'type');
        $this->assertSame(['listing.published', 'listing.under_offer', 'listing.sold'], array_values(array_filter($types, fn ($t) => $t !== 'listing.updated')));
        $this->assertContains('listing.updated', $types);
        $this->assertSame([$listing->public_id], array_values(array_unique(array_column((array) $response->json('data'), 'listing_id'))));

        $next = (string) $response->json('next_cursor');
        $this->withToken($token)->getJson('/api/v1/changes?since='.$next)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_an_expired_cursor_returns_410_with_a_fresh_one(): void
    {
        ['token' => $token] = $this->partner();
        $this->listing();
        $this->listing();
        $min = (int) DB::table('outbox_events')->min('id');
        DB::table('outbox_events')->where('id', $min)->delete();
        DB::table('outbox_events')->where('id', $min + 1)->delete();

        $this->withToken($token)->getJson('/api/v1/changes?since='.$min)->assertStatus(410)->assertJsonPath('error', 'cursor_expired');
    }

    public function test_destination_partners_report_their_status(): void
    {
        $this->seed(PortalSeeder::class);
        $portal = Portal::query()->where('key', 'homely')->firstOrFail();
        $listing = $this->listing();
        ['token' => $token] = $this->partner(['listings:read', 'listings:status'], $portal->id);

        $this->withToken($token)->postJson('/api/v1/listings/'.$listing->public_id.'/portal-status', ['status' => 'refused'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/listings/'.$listing->public_id.'/portal-status', ['status' => 'live', 'ad_url' => 'https://www.homely.com.au/homes/1'])->assertOk();
        $state = ListingPortalState::query()->where('listing_id', $listing->id)->where('portal_id', $portal->id)->firstOrFail();
        $this->assertSame(PortalListingStatus::Live, $state->status);
        $this->assertSame('https://www.homely.com.au/homes/1', $state->ad_url);

        ['token' => $plain] = $this->partner(['listings:read', 'listings:status']);
        $this->withToken($plain)->postJson('/api/v1/listings/'.$listing->public_id.'/portal-status', ['status' => 'live'])->assertForbidden();
    }

    public function test_agency_principals_manage_partners_and_agents_cannot(): void
    {
        $this->actingAs($this->principal)->post('http://'.config('soldly.domains.platform', 'soldly.test').'/agency/api', ['name' => 'Coastal Homes', 'scopes' => ['listings:read']])
            ->assertRedirect()->assertSessionHas('api_secret');
        $client = ApiClient::query()->where('agency_id', $this->agency->id)->firstOrFail();
        $this->assertSame(['listings:read'], $client->scopes);

        $this->actingAs($this->principal)->get('/agency/api')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agency/api-partners')->has('clients', 1)->where('clients.0.name', 'Coastal Homes')->missing('clients.0.secret_hash'));

        $old = $client->secret_hash;
        $this->actingAs($this->principal)->post("/agency/api/{$client->id}/secret")->assertSessionHas('api_secret');
        $this->assertNotSame($old, $client->fresh()?->secret_hash);
        $this->actingAs($this->principal)->post("/agency/api/{$client->id}/toggle");
        $this->assertSame('disabled', $client->fresh()?->status);

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get('/agency/api')->assertForbidden();

        $other = Agency::factory()->create();
        $theirs = app(ApiClients::class)->create($other, 'Theirs', ['listings:read'], null)['client'];
        $this->actingAs($this->principal)->post("/agency/api/{$theirs->id}/toggle")->assertNotFound();

        $this->actingAs($this->principal)->delete("/agency/api/{$client->id}");
        $this->assertNull($client->fresh());
    }

    public function test_the_developers_guide_and_openapi_file_are_published(): void
    {
        $this->get('/developers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('platform/developers')->where('rate', 120)->has('events', 5));
        $this->get('/developers/openapi-v1.yaml')->assertOk()->assertSee('openapi: 3.1.0', false);
    }

    public function test_old_tokens_and_call_logs_are_pruned(): void
    {
        ['client' => $client, 'token' => $token] = $this->partner(['listings:read']);
        $this->withToken($token)->getJson('/api/v1/listings')->assertOk();
        DB::table('api_request_logs')->insert(['api_client_id' => $client->id, 'method' => 'GET', 'path' => '/old', 'status' => 200, 'duration_ms' => 3, 'created_at' => now()->subDays(31)]);
        $this->travel(2)->hours();

        $this->artisan('soldly:api:prune')->assertSuccessful();
        $this->assertSame(0, DB::table('api_tokens')->count());
        $this->assertSame(['/api/v1/listings'], DB::table('api_request_logs')->pluck('path')->all());
    }
}
