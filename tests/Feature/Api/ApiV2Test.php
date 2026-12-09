<?php

namespace Tests\Feature\Api;

use App\Console\Commands\WriteOpenApi;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Enums\BillingInterval;
use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Api\ApiClients;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\Notifications\ApiV1Retiring;
use App\Domain\Api\V2\OpenApiV2;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\Contact\Models\Contact;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiV2Test extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Http::preventStrayRequests();
        Notification::fake();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->seed(AgencyPlanSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'status' => AgencyStatus::Active]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $this->sam->id, 'slug' => 'sam-agent', 'phone' => '0400 111 222', 'title' => 'Sales agent', 'show_on_storefront' => true]);
    }

    /**
     * @param  list<string>  $scopes
     */
    private function token(array $scopes, ?Agency $agency = null): string
    {
        ['client' => $client, 'secret' => $secret] = app(ApiClients::class)->create($agency ?? $this->agency, 'Coastal Homes', $scopes, $this->principal);

        return (string) $this->postJson('/api/v2/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->client_id, 'client_secret' => $secret])->assertOk()->json('access_token');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $this->sam->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, ...$attributes]);
    }

    public function test_listings_carry_inspections_agents_and_etags_and_errors_are_problem_details(): void
    {
        $listing = $this->listing();
        Inspection::query()->create(['listing_id' => $listing->id, 'type' => 'open_home', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'capacity' => 10]);
        $token = $this->token(['listings:read']);

        $response = $this->withToken($token)->getJson('/api/v2/listings')->assertOk()
            ->assertJsonPath('data.0.id', $listing->public_id)->assertJsonPath('data.0.inspections.0.places_left', 10)->assertJsonPath('data.0.agents.0.name', 'Sam Agent');
        $response->assertHeader('RateLimit-Limit', '120');
        $etag = (string) $response->headers->get('ETag');
        $this->withToken($token)->withHeaders(['If-None-Match' => $etag])->getJson('/api/v2/listings')->assertStatus(304);

        $this->withToken($token)->getJson("/api/v2/listings/{$listing->public_id}?fields=price,address")->assertOk()
            ->assertJsonStructure(['data' => ['id', 'price', 'address']])->assertJsonMissingPath('data.headline');

        $this->withToken($token)->getJson('/api/v2/enquiries')->assertStatus(403)->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'insufficient_scope')->assertJsonPath('status', 403);
        $this->withToken($token)->getJson('/api/v2/listings/nope')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->flushHeaders()->getJson('/api/v2/listings')->assertUnauthorized()->assertJsonPath('code', 'invalid_token');
        $this->flushHeaders()->withToken($token)->getJson('/api/v2/listings?status=bogus')->assertStatus(422)->assertJsonPath('code', 'invalid')->assertJsonStructure(['errors' => ['status']]);
    }

    public function test_limits_follow_the_plan_and_v1_answers_carry_deprecation_headers(): void
    {
        $token = $this->token(['listings:read']);
        $this->withToken($token)->getJson('/api/v2/listings')->assertHeader('RateLimit-Limit', '120');
        AgencySubscription::query()->create(['agency_id' => $this->agency->id, 'agency_plan_id' => AgencyPlan::query()->where('slug', 'pro')->value('id'), 'interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active]);
        $this->withToken($token)->getJson('/api/v2/listings')->assertHeader('RateLimit-Limit', '300')->assertHeaderMissing('Sunset');

        $v1 = $this->withToken($token)->getJson('/api/v1/listings')->assertOk();
        $this->assertNotNull($v1->headers->get('Deprecation'));
        $this->assertStringContainsString('2028', (string) $v1->headers->get('Sunset'));
    }

    public function test_sold_results_hide_undisclosed_prices_and_streets_without_consent(): void
    {
        $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now()->subMonth(), 'sold_price' => 1500000, 'sold_price_disclosed' => true, 'just_sold_consent' => true]);
        $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now()->subMonth(), 'sold_price' => 990000, 'sold_price_disclosed' => false, 'street_number' => '14', 'just_sold_consent' => null]);
        $this->listing(['status' => ListingStatus::Sold, 'sold_at' => now()->subYears(2), 'sold_price' => 1, 'sold_price_disclosed' => true]);
        $token = $this->token(['listings:read', 'listings:sold']);

        $data = $this->withToken($token)->getJson('/api/v2/sold')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame(1500000, $data[0]['price']['sold_price']);
        $this->assertSame('12', $data[0]['address']['street_number']);
        $this->assertNull($data[1]['price']['sold_price']);
        $this->assertNull($data[1]['address']['street_number']);
        $this->assertStringNotContainsString('Harbour St', $data[1]['address']['display']);
        $this->withToken($this->token(['listings:read']))->getJson('/api/v2/sold')->assertStatus(403);
    }

    public function test_partners_send_enquiries_that_land_in_the_inbox_once_with_their_name(): void
    {
        $listing = $this->listing();
        $token = $this->token(['enquiries:read', 'enquiries:write']);
        $body = ['listing_id' => $listing->public_id, 'name' => 'Bea Buyer', 'email' => 'bea@buyer.test', 'message' => 'Still available?',
            'marketing_consent' => ['given' => true, 'wording' => 'Yes, Harbour Realty can email me about homes like this one.']];

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'enq-1'])->postJson('/api/v2/enquiries', $body)->assertCreated()
            ->assertJsonPath('data.source', 'partner')->assertJsonPath('data.source_name', 'Coastal Homes');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'enq-1'])->postJson('/api/v2/enquiries', $body)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'enq-1'])->postJson('/api/v2/enquiries', [...$body, 'message' => 'Different'])->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reused');
        $this->assertSame(1, Enquiry::acrossAgencies()->count());
        $this->assertTrue(DB::table('conversations')->where('listing_id', $listing->id)->exists(), 'it reached the inbox');
        $contact = Contact::query()->withoutGlobalScopes()->where('email', 'bea@buyer.test')->sole();
        $this->assertSame('Yes, Harbour Realty can email me about homes like this one.', $contact->consents()->value('wording'));

        $this->flushHeaders()->withToken($token)->postJson('/api/v2/enquiries', [...$body, 'marketing_consent' => ['given' => true]])->assertStatus(422)->assertJsonStructure(['errors' => ['marketing_consent.wording']]);
        $this->withToken($token)->getJson('/api/v2/enquiries')->assertOk()->assertJsonPath('data.0.email', 'bea@buyer.test');

        $other = Agency::factory()->create();
        $foreign = Listing::factory()->create(['agency_id' => $other->id, 'status' => ListingStatus::Active]);
        $this->withToken($token)->postJson('/api/v2/enquiries', [...$body, 'listing_id' => $foreign->public_id])->assertStatus(422)->assertJsonPath('code', 'listing_not_open');
    }

    public function test_partners_book_and_cancel_only_their_own_bookings(): void
    {
        $listing = $this->listing();
        $inspection = Inspection::query()->create(['listing_id' => $listing->id, 'type' => 'open_home', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'capacity' => 2]);
        $token = $this->token(['inspections:read', 'inspections:book']);

        $this->withToken($token)->getJson('/api/v2/inspections')->assertOk()->assertJsonPath('data.0.listing_id', $listing->public_id);
        $id = $this->withToken($token)->postJson("/api/v2/inspections/{$inspection->id}/bookings", ['name' => 'Cam', 'email' => 'cam@buyer.test', 'people' => 2])->assertCreated()->json('data.id');
        $this->withToken($token)->postJson("/api/v2/inspections/{$inspection->id}/bookings", ['name' => 'Dee', 'email' => 'dee@buyer.test'])->assertStatus(409)->assertJsonPath('code', 'not_bookable');
        $this->assertSame('api', InspectionBooking::query()->whereKey((int) $id)->value('source'));

        $other = $this->token(['inspections:read', 'inspections:book']);
        $this->withToken($other)->deleteJson("/api/v2/bookings/{$id}")->assertNotFound();
        $this->withToken($token)->deleteJson("/api/v2/bookings/{$id}")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_agents_offices_and_consent_checks_one_person_at_a_time(): void
    {
        $token = $this->token(['agency:read', 'contacts:consent']);
        $this->withToken($token)->getJson('/api/v2/agents')->assertOk()->assertJsonPath('data.0.id', 'sam-agent')->assertJsonPath('data.0.phone', '0400 111 222');
        $c = Contact::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'name' => 'Eve', 'email' => 'Eve@buyer.test', 'kind' => 'buyer', 'source' => 'test']);
        $c->consents()->create(['purpose' => 'marketing', 'channel' => 'email', 'source' => 'test', 'given_at' => now()]);

        $this->withToken($token)->getJson('/api/v2/contacts/consent?email=eve@buyer.test')->assertOk()->assertJsonPath('data.marketing', true)->assertJsonPath('data.channels', ['email']);
        $this->withToken($token)->postJson('/api/v2/contacts/unsubscribe', ['email' => 'eve@buyer.test'])->assertOk();
        $this->assertNotNull($c->refresh()->opted_out_at);
        $this->withToken($token)->getJson('/api/v2/contacts/consent?email=eve@buyer.test')->assertJsonPath('data.marketing', false)->assertJsonPath('data.unsubscribed', true);
        $this->withToken($token)->getJson('/api/v2/contacts/consent')->assertStatus(422);
    }

    public function test_webhooks_and_the_change_feed_carry_v2_events_and_v1_clients_keep_v1(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        ['client' => $v2] = app(ApiClients::class)->create($this->agency, 'New partner', ['listings:read', 'enquiries:read', 'inspections:read', 'webhooks', 'changes'], $this->principal);
        app(Webhooks::class)->create($v2, 'https://hooks.example.com/v2', Webhooks::eventsFor($v2), $this->principal);
        ['client' => $v1] = app(ApiClients::class)->create($this->agency, 'Old partner', ['listings:read', 'webhooks'], $this->principal);
        $v1->forceFill(['api_version' => 'v1'])->save();
        app(Webhooks::class)->create($v1, 'https://hooks.example.com/v1', Webhooks::EVENTS, $this->principal);

        $listing = $this->listing(['status' => ListingStatus::PendingApproval, 'listed_at' => null]);
        $listing->moveTo(ListingStatus::Active);
        $listing->forceFill(['price_min' => 1100000, 'price_max' => 1200000])->save();
        app(Inspections::class)->schedule($listing, ['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addMinutes(30)], $this->principal);
        app(ListingEnquiries::class)->receive($listing, ['name' => 'Fin', 'email' => 'fin@buyer.test']);

        $v2Types = WebhookDelivery::query()->whereHas('endpoint', fn ($q) => $q->where('api_client_id', $v2->id))->pluck('event_type')->all();
        $this->assertEqualsCanonicalizing(['listing.published', 'listing.price_changed', 'inspection.scheduled', 'enquiry.received'], $v2Types);
        $v1Types = WebhookDelivery::query()->whereHas('endpoint', fn ($q) => $q->where('api_client_id', $v1->id))->pluck('event_type')->all();
        $this->assertEqualsCanonicalizing(['listing.published', 'listing.updated'], $v1Types);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://hooks.example.com/v2' && $r['type'] === 'enquiry.received' && $r['api_version'] === 'v2' && $r['data']['enquiry']['email'] === 'fin@buyer.test');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://hooks.example.com/v1' && $r['type'] === 'listing.published' && ! isset($r['data']['listing']['inspections']));

        // The change feed: everything this partner's scopes allow, one resource at a time if asked.
        $t = $this->tokenFor($v2);
        $feed = $this->withToken($t)->getJson('/api/v2/changes')->assertOk()->json('data');
        $this->assertContains('enquiry.received', array_column($feed, 'type'));
        $this->assertSame(['inspection'], array_values(array_unique(array_column($this->withToken($t)->getJson('/api/v2/changes?resource=inspection')->json('data'), 'resource'))));
    }

    private function tokenFor(ApiClient $client): string
    {
        $secret = app(ApiClients::class)->rotate($client, $this->principal);

        return (string) $this->postJson('/api/v2/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->client_id, 'client_secret' => $secret])->json('access_token');
    }

    public function test_the_openapi_document_is_generated_and_covers_every_v2_route(): void
    {
        $this->assertSame(WriteOpenApi::yaml(), file_get_contents(public_path('developers/openapi-v2.yaml')), 'Run php artisan soldly:openapi and commit the result.');
        $documented = array_map(fn (string $p) => preg_replace('/\{[a-z]+\}/', '{}', $p), OpenApiV2::paths());
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v2/')) {
                $this->assertContains(preg_replace('/\{[a-z]+\}/', '{}', substr($route->uri(), 6)), $documented, $route->uri().' is missing from the OpenAPI document');
            }
        }
        $this->artisan('soldly:openapi --check')->assertSuccessful();
    }

    public function test_partners_still_on_v1_get_a_monthly_reminder(): void
    {
        $token = $this->token(['listings:read']);
        $this->withToken($token)->getJson('/api/v1/listings')->assertOk();
        $this->artisan('soldly:api:v1-notice')->assertSuccessful();
        Notification::assertSentTo($this->principal, ApiV1Retiring::class);
    }
}
