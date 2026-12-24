<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Developer\Models\AppClient;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Sre\SreConnect;
use App\Domain\Sre\SreFeed;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\PortalStatus;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 63.1: "Connect Soldly" from socialrealestate.ai, for agencies and agents. */
class ConnectSoldlyTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://sre.test/integrations/soldly/callback';

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $kim;

    /** @var array{live: string, sandbox: string, webhook: string} */
    private array $secrets;

    private string $clientId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'sre.connect_redirect_uris' => [self::REDIRECT], 'sre.connect_webhook_url' => 'https://sre.test/api/integrations/soldly/webhooks']);
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        Http::fake(['https://sre.test/*' => Http::response('', 202)]);
        $this->seed(PortalSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_verified_at' => now(), 'abn' => '51824753556', 'licence_number' => '20123']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Sam Agent']);
        $this->kim = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Kim Agent']);
        $admin = User::factory()->superAdmin()->create();

        $result = app(SreConnect::class)->install($admin, [self::REDIRECT], 'https://sre.test/api/integrations/soldly/webhooks');
        $this->secrets = $result['secrets'] ?? throw new \RuntimeException('no secrets');
        $this->clientId = (string) AppClient::query()->where('developer_app_id', $result['app']->id)->where('environment', 'live')->value('client_id');
    }

    /** @param  array<string, mixed>  $attributes */
    private function listing(User $lead, array $attributes = []): Listing
    {
        return Listing::factory()->create(['agency_id' => $this->agency->id, 'lead_agent_id' => $lead->id, 'status' => ListingStatus::Active, 'listed_at' => now()->subDay(),
            'street_number' => '12', 'street_name' => 'Harbour St', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'display_street_address' => true, ...$attributes]);
    }

    /** @return array{verifier: string, query: array<string, string>} */
    private function authorizeQuery(string $who = 'agency'): array
    {
        $verifier = str_repeat('v', 50);

        return ['verifier' => $verifier, 'query' => [
            'response_type' => 'code', 'client_id' => $this->clientId, 'redirect_uri' => self::REDIRECT, 'scope' => implode(' ', SreConnect::SCOPES),
            'state' => 'xyz', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'who' => $who,
        ]];
    }

    /**
     * Approves on Soldly as $user and swaps the code: the token answer.
     *
     * @return array<string, mixed>
     */
    private function connect(User $user, string $who = 'agency'): array
    {
        ['verifier' => $verifier, 'query' => $query] = $this->authorizeQuery($who);
        $response = $this->actingAs($user)->post('http://localhost/oauth/authorize', ['approve' => true, 'query' => $query, 'scopes' => SreConnect::SCOPES, 'agency_id' => $this->agency->id]);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v2/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $this->clientId, 'client_secret' => $this->secrets['live'],
            'code' => $params['code'] ?? '', 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json();
    }

    public function test_the_install_command_sets_up_a_trusted_app_and_shows_secrets_only_once(): void
    {
        $app = app(SreConnect::class)->app();
        $this->assertNotNull($app);
        $this->assertSame('approved', $app->review_status);
        $this->assertTrue($app->canConnect());
        $this->assertSame([self::REDIRECT], $app->redirect_uris);
        $this->assertSame('https://sre.test/api/integrations/soldly/webhooks', $app->webhook_url);

        $this->assertSame(0, Artisan::call('soldly:sre:connect-install'));
        $out = Artisan::output();
        $this->assertStringContainsString($this->clientId, $out);
        $this->assertStringNotContainsString($this->secrets['live'], $out);
        $this->assertStringContainsString('not shown again', $out);
    }

    public function test_an_agency_connects_and_sre_reads_every_listing_with_status_all_whatever_the_plan(): void
    {
        $live = $this->listing($this->sam);
        $sold = $this->listing($this->kim, ['status' => ListingStatus::Sold]);
        $withdrawn = $this->listing($this->kim, ['status' => ListingStatus::Withdrawn]);
        $this->listing($this->kim, ['status' => ListingStatus::Draft, 'listed_at' => null]); // never public: not sent

        $token = $this->connect($this->principal);
        $this->assertSame('agency', $token['connection']['type']);
        $this->assertSame('Harbour Realty', $token['connection']['agency']['name']);
        $this->assertSame('51824753556', $token['connection']['agency']['abn']);
        // The same at the top level, as SRE reads it.
        $this->assertSame($token['connection']['id'], $token['connection_id']);
        $this->assertSame('agency', $token['type']);
        $this->assertSame('Harbour Realty', $token['agency_name']);
        $this->assertArrayHasKey('refresh_token', $token);

        $ids = collect($this->withToken($token['access_token'])->getJson('/api/v2/listings?status=all')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertEqualsCanonicalizing([$live->public_id, $sold->public_id, $withdrawn->public_id], $ids);

        // The connection is a listing destination and has the SRE portal, whatever the plan says about the API.
        $grant = ApiClient::query()->where('client_id', $token['connection']['id'])->sole();
        $this->assertSame(SreConnect::portalId(), $grant->portal_id);
        $this->assertNotNull($grant->full_sync_at);
    }

    public function test_a_full_read_is_allowed_once_every_five_minutes_but_pages_and_changes_carry_on(): void
    {
        $this->listing($this->sam);
        $this->listing($this->sam);
        $token = $this->connect($this->principal)['access_token'];

        $first = $this->withToken($token)->getJson('/api/v2/listings?status=all&limit=1')->assertOk();
        $this->withToken($token)->getJson('/api/v2/listings?status=all&limit=1&cursor='.$first->json('next_cursor'))->assertOk(); // next page is fine
        $this->withToken($token)->getJson('/api/v2/listings?status=all')->assertStatus(429)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'full_sync_too_soon'))->assertHeader('Retry-After');
        $this->withToken($token)->getJson('/api/v2/changes')->assertOk();

        $this->travel(6)->minutes();
        $token = $this->connect($this->principal)['access_token'];
        $this->withToken($token)->getJson('/api/v2/listings?status=all')->assertOk();
    }

    public function test_an_agent_connects_just_the_listings_they_lead(): void
    {
        $mine = $this->listing($this->sam);
        $theirs = $this->listing($this->kim);

        // Without who=agent an agent can't connect (only principals and admins can).
        ['query' => $query] = $this->authorizeQuery('agency');
        $this->actingAs($this->sam)->get('http://localhost/oauth/authorize?'.http_build_query($query))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('problem', fn (string $m) => str_contains($m, 'principal')));
        ['query' => $query] = $this->authorizeQuery('agent');
        $this->actingAs($this->sam)->get('http://localhost/oauth/authorize?'.http_build_query($query))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('problem', null)->where('forAgent', true));

        $token = $this->connect($this->sam, 'agent');
        $this->assertSame('agent', $token['connection']['type']);
        $this->assertSame('Sam Agent', $token['connection']['agent']['name']);

        $ids = collect($this->withToken($token['access_token'])->getJson('/api/v2/listings?status=all')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$mine->public_id], $ids);
        $this->withToken($token['access_token'])->getJson('/api/v2/listings/'.$theirs->public_id)->assertNotFound();

        // Changes and webhooks follow the same rule.
        $theirs->forceFill(['price_display' => 'Offers over $1.2m'])->save();
        $mine->forceFill(['price_display' => 'Offers over $900k'])->save();
        app(Outbox::class)->record('listing', $theirs->id, 'listing.updated', [], $this->agency->id);
        app(Outbox::class)->record('listing', $mine->id, 'listing.updated', [], $this->agency->id);
        $changes = collect($this->withToken($token['access_token'])->getJson('/api/v2/changes')->assertOk()->json('data'));
        $this->assertTrue($changes->every(fn ($c) => $c['listing_id'] === $mine->public_id));

        // The agent and the agency can both be connected; each is its own connection.
        $agency = $this->connect($this->principal);
        $this->assertNotSame($agency['connection']['id'], $token['connection']['id']);
        $this->assertCount(2, app(SreConnect::class)->connections($this->agency->id));
    }

    public function test_errors_say_whether_to_refresh_reconnect_or_wait(): void
    {
        $token = $this->connect($this->principal);

        $this->travel(61)->minutes();
        $this->withToken($token['access_token'])->getJson('/api/v2/listings')->assertStatus(401)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'token_expired'));

        $fresh = $this->postJson('/api/v2/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $this->clientId, 'client_secret' => $this->secrets['live'], 'refresh_token' => $token['refresh_token']])->assertOk()->json();
        $this->withToken($fresh['access_token'])->getJson('/api/v2/listings')->assertOk();

        $this->agency->forceFill(['status' => AgencyStatus::Suspended])->save();
        $this->withToken($fresh['access_token'])->getJson('/api/v2/listings')->assertStatus(403)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'agency_paused'));
        $this->agency->forceFill(['status' => AgencyStatus::Active])->save();

        $grant = ApiClient::query()->where('client_id', $token['connection']['id'])->sole();
        app(SreConnect::class)->disconnect($grant, $this->principal);
        $this->withToken($fresh['access_token'])->getJson('/api/v2/listings')->assertStatus(401);
        $this->withToken('not-a-token')->getJson('/api/v2/listings')->assertStatus(401)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'invalid_token'));
    }

    public function test_disconnecting_on_soldly_tells_sre_and_ends_the_tokens(): void
    {
        $token = $this->connect($this->principal);
        $grant = ApiClient::query()->where('client_id', $token['connection']['id'])->sole();

        app(SreConnect::class)->requestResync($grant, $this->principal);
        $this->assertTrue(WebhookDelivery::query()->where('event_type', 'connection.resync_requested')->exists());
        $this->assertNotNull($grant->fresh()?->resync_requested_at);

        app(SreConnect::class)->disconnect($grant, $this->principal);
        $revoked = WebhookDelivery::query()->where('event_type', 'connection.revoked')->sole();
        $this->assertSame($token['connection']['id'], $revoked->payload['data']['connection_id']);
        $this->assertSame('disabled', $grant->fresh()?->status);
        $this->withToken($token['access_token'])->getJson('/api/v2/listings')->assertStatus(401)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'connection_revoked'));
        $this->postJson('/api/v2/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $this->clientId, 'client_secret' => $this->secrets['live'], 'refresh_token' => $token['refresh_token']])->assertStatus(400);
    }

    public function test_sre_can_revoke_from_its_side(): void
    {
        $token = $this->connect($this->principal);

        $this->postJson('/api/v2/oauth/revoke', ['client_id' => $this->clientId, 'client_secret' => 'wrong', 'token' => $token['refresh_token']])->assertStatus(401);
        $this->postJson('/api/v2/oauth/revoke', ['client_id' => $this->clientId, 'client_secret' => $this->secrets['live'], 'token' => 'unknown'])->assertOk();
        $this->assertCount(1, app(SreConnect::class)->connections($this->agency->id));

        $this->postJson('/api/v2/oauth/revoke', ['client_id' => $this->clientId, 'client_secret' => $this->secrets['live'], 'token' => $token['refresh_token']])->assertOk();
        $this->assertCount(0, app(SreConnect::class)->connections($this->agency->id));
    }

    public function test_sre_reports_draft_and_soldly_stops_its_own_push_for_connected_listings(): void
    {
        $listing = $this->listing($this->sam);
        $this->agency->forceFill(['sre_feed' => true])->save();
        $this->assertTrue(SreFeed::wants($listing));

        $token = $this->connect($this->principal)['access_token'];
        $this->assertFalse(SreFeed::wants($listing)); // SRE reads it itself now: never sent twice

        $this->withToken($token)->postJson('/api/v2/listings/'.$listing->public_id.'/portal-status', ['status' => 'draft', 'reason' => 'Choose a package on socialrealestate.ai to publish.'])->assertOk();
        $state = ListingPortalState::query()->where('listing_id', $listing->id)->where('portal_id', SreConnect::portalId())->sole();
        $this->assertSame(PortalListingStatus::Draft, $state->status);
        $this->assertSame('Choose a package on socialrealestate.ai to publish.', $state->last_error);
        // The listing's Portals panel shows it, with what SRE needs.
        $sre = collect(app(PortalStatus::class)->for($listing->fresh() ?? $listing))->firstWhere('key', 'socialrealestate');
        // (This test listing has no photo, so a fix comes first; a complete listing shows the draft label.)
        $this->assertSame('Draft: choose a package there', PortalStatus::LABELS['draft']);
        $this->assertStringContainsString('needs: Choose a package', (string) collect($sre['problems'] ?? [])->firstWhere('key', 'portal_draft')['message']);
        $this->assertSame('Draft on the portal', $state->status->label());
        $this->assertSame(1, app(SreConnect::class)->statusCounts(ApiClient::query()->where('developer_app_id', app(SreConnect::class)->app()?->id)->sole())['draft'] ?? 0);
    }

    public function test_a_lost_refresh_answer_can_be_fetched_again_for_a_minute_but_not_later(): void
    {
        $token = $this->connect($this->principal);
        $refresh = fn () => $this->postJson('/api/v2/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $this->clientId, 'client_secret' => $this->secrets['live'], 'refresh_token' => $token['refresh_token']]);

        $first = $refresh()->assertOk()->json();
        $again = $refresh()->assertOk()->json(); // the answer was lost: same answer again
        $this->assertSame($first['access_token'], $again['access_token']);
        $this->assertSame($first['refresh_token'], $again['refresh_token']);
        $this->withToken($again['access_token'])->getJson('/api/v2/listings')->assertOk();

        $this->travel(2)->minutes();
        $refresh()->assertStatus(400); // reused later: it may have leaked, so every token ends
        $this->withToken($first['access_token'])->getJson('/api/v2/listings')->assertStatus(401);
    }

    public function test_webhooks_carry_the_connection_id_and_agents_come_with_their_email(): void
    {
        $profile = fn (User $u) => AgentProfile::query()->withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'user_id' => $u->id, 'slug' => Str::slug($u->name), 'show_on_storefront' => false]);
        $profile($this->sam);
        $profile($this->kim);

        $agency = $this->connect($this->principal);
        $agents = collect($this->withToken($agency['access_token'])->getJson('/api/v2/agents')->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing([$this->sam->email, $this->kim->email], $agents->pluck('email')->all()); // hidden from the website, still matched

        $this->travel(6)->minutes();
        $agent = $this->connect($this->sam, 'agent');
        $this->assertSame([$this->sam->email], collect($this->withToken($agent['access_token'])->getJson('/api/v2/agents')->assertOk()->json('data'))->pluck('email')->all());

        $listing = $this->listing($this->sam);
        app(Outbox::class)->record('listing', $listing->id, 'listing.status_changed', ['from' => 'draft', 'to' => 'active'], $this->agency->id);
        app(Outbox::class)->flush();
        $deliveries = WebhookDelivery::query()->where('event_type', 'listing.published')->get();
        $this->assertCount(2, $deliveries); // the agency's connection and Sam's
        $this->assertEqualsCanonicalizing([$agency['connection_id'], $agent['connection_id']], $deliveries->map(fn ($d) => $d->payload['connection_id'])->all());
    }
}
