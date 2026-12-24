<?php

namespace Tests\Feature\Developer;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Developer\Models\AppClient;
use App\Domain\Developer\Models\Developer;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Sandbox;
use App\Domain\Developer\WebhookTester;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DeveloperPortalTest extends TestCase
{
    use RefreshDatabase;

    private const PORTAL = 'http://developers.soldly.test';

    /** The platform host, named in full because test requests keep the last request's host. */
    private const PLATFORM = 'http://localhost';

    private const CALLBACK = 'https://partner.example.com/soldly/callback';

    private Agency $agency;

    private User $principal;

    private User $dev;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.developers' => 'developers.soldly.test']);
        Http::preventStrayRequests();
        Notification::fake();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->dev = User::factory()->withTwoFactor()->create(['email' => 'dev@partner.example.com']);
        app(DeveloperApps::class)->register($this->dev, ['business_name' => 'Partner Pty Ltd', 'country' => 'AU', 'abn' => '51 824 753 556']);
    }

    /**
     * @param  list<string>  $scopes
     * @return array{app: DeveloperApp, secrets: array<string, string>}
     */
    private function makeApp(array $scopes = ['listings:read', 'webhooks']): array
    {
        $developer = Developer::query()->where('user_id', $this->dev->id)->sole();

        return app(DeveloperApps::class)->create($developer, ['name' => 'Partner Homes', 'description' => 'Shows listings on partner sites.', 'scopes' => $scopes, 'redirect_uris' => [self::CALLBACK]], $this->dev);
    }

    private function client(DeveloperApp $app, string $env): AppClient
    {
        return AppClient::query()->where('developer_app_id', $app->id)->where('environment', $env)->sole();
    }

    /**
     * @return array{verifier: string, query: array<string, string>}
     */
    private function authorizeQuery(DeveloperApp $app, string $env = 'live'): array
    {
        $verifier = str_repeat('v', 50);

        return ['verifier' => $verifier, 'query' => [
            'response_type' => 'code', 'client_id' => $this->client($app, $env)->client_id, 'redirect_uri' => self::CALLBACK, 'scope' => implode(' ', $app->scopes),
            'state' => 'xyz', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]];
    }

    /** Approve as the principal and return the code. */
    private function approve(DeveloperApp $app, array $query): string
    {
        $response = $this->actingAs($this->principal)->post(self::PLATFORM.'/oauth/authorize', ['approve' => true, 'query' => $query, 'scopes' => $app->scopes, 'agency_id' => $this->agency->id]);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('xyz', $params['state']);

        return (string) $params['code'];
    }

    public function test_the_portal_has_its_own_host_and_its_pages_need_a_developer_with_two_factor(): void
    {
        $this->get(self::PORTAL.'/')->assertInertia(fn (AssertableInertia $p) => $p->component('developer/home')->where('signedIn', false));
        $this->get(self::PORTAL.'/docs/reference-v1')->assertInertia(fn (AssertableInertia $p) => $p->component('developer/docs')->where('reference.operations.0.path', '/oauth/token'));
        $this->get(self::PORTAL.'/apps')->assertRedirect(self::PORTAL.'/login');
        $this->get(self::PORTAL.'/about')->assertNotFound();
        $this->get(self::PLATFORM.'/apps')->assertNotFound();

        $this->post(self::PORTAL.'/signup', ['name' => 'Nia Dev', 'email' => 'nia@builder.example.com', 'password' => 'a-long-Passw0rd!', 'password_confirmation' => 'a-long-Passw0rd!',
            'business_name' => 'Builder', 'country' => 'NZ', 'terms' => true])->assertRedirect('/apps');
        $nia = User::query()->where('email', 'nia@builder.example.com')->sole();
        $this->assertSame('NZ', Developer::query()->where('user_id', $nia->id)->value('country'));
        $this->actingAs($nia)->get(self::PORTAL.'/apps')->assertRedirect('/settings/two-factor');
        $this->actingAs($this->principal)->get(self::PORTAL.'/apps')->assertRedirect('/signup');
        $this->actingAs($this->dev)->get(self::PORTAL.'/apps')->assertInertia(fn (AssertableInertia $p) => $p->component('developer/apps'));
        $this->actingAs($this->dev)->get(self::PORTAL.'/dashboard')->assertRedirect('/apps');
        $this->post(self::PORTAL.'/signup', ['business_name' => 'X', 'country' => 'AU'])->assertSessionHasErrors(['terms']);
    }

    public function test_apps_get_sandbox_and_live_keys_and_personal_scopes_wait_for_review(): void
    {
        $this->actingAs($this->dev)->post(self::PORTAL.'/apps', ['name' => 'Leads Sync', 'description' => 'Sends enquiries to our CRM.', 'scopes' => ['listings:read', 'enquiries:read'], 'redirect_uris' => ['http://partner.example.com/cb']])
            ->assertSessionHasErrors('redirect_uris.0');
        $this->actingAs($this->dev)->post(self::PORTAL.'/apps', ['name' => 'Leads Sync', 'description' => 'Sends enquiries to our CRM.', 'scopes' => ['listings:read', 'enquiries:read'], 'redirect_uris' => [self::CALLBACK]])
            ->assertSessionHasNoErrors()->assertSessionHas('secrets', fn (array $s) => str_starts_with($s['sandbox'], 'sk_test_') && str_starts_with($s['live'], 'sk_live_'));
        $app = DeveloperApp::query()->sole();
        $this->assertSame('pending', $app->review_status);
        $this->assertFalse($app->canConnect());
        $this->actingAs($this->dev)->get(self::PORTAL."/apps/{$app->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('developer/app')->has('clients', 2)->where('app.needs_review', true));

        // Someone else's app is not found.
        $other = User::factory()->withTwoFactor()->create();
        app(DeveloperApps::class)->register($other, ['business_name' => 'Other', 'country' => 'AU']);
        $this->actingAs($other)->get(self::PORTAL."/apps/{$app->id}")->assertNotFound();

        // A principal can't connect it yet.
        $this->actingAs($this->principal)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query($this->authorizeQuery($app)['query']))
            ->assertInertia(fn (AssertableInertia $p) => $p->component('developer/authorize')->where('problem', fn (string $m) => str_contains($m, 'review')));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get(self::PLATFORM.'/admin/developers')->assertInertia(fn (AssertableInertia $p) => $p->component('areas/admin/developers')->where('apps.0.review_status', 'pending'));
        $this->actingAs($admin)->post(self::PLATFORM."/admin/developer-apps/{$app->id}/review", ['approve' => false])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(self::PLATFORM."/admin/developer-apps/{$app->id}/review", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertTrue($app->refresh()->canConnect());

        // Asking for more personal information goes back to review.
        $this->actingAs($this->dev)->put(self::PORTAL."/apps/{$app->id}", ['name' => 'Leads Sync', 'description' => 'More.', 'scopes' => ['listings:read', 'enquiries:read', 'contacts:consent'], 'redirect_uris' => [self::CALLBACK]])
            ->assertSessionHasNoErrors();
        $this->assertSame('pending', $app->refresh()->review_status);
    }

    public function test_the_sandbox_gives_a_token_and_sample_data_that_stays_out_of_everything_else(): void
    {
        ['app' => $app, 'secrets' => $secrets] = $this->makeApp();
        $sandbox = $this->client($app, 'sandbox');

        $token = $this->postJson(self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $sandbox->client_id, 'client_secret' => $secrets['sandbox']])->assertOk()->json('access_token');
        $this->postJson(self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $this->client($app, 'live')->client_id, 'client_secret' => $secrets['live']])
            ->assertStatus(400)->assertJsonPath('error', 'unauthorized_client');
        $this->postJson(self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $sandbox->client_id, 'client_secret' => 'wrong'])->assertStatus(401);

        $listings = $this->withToken((string) $token)->getJson(self::PLATFORM.'/api/v1/listings')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(20, count($listings));
        $sandboxAgency = app(Sandbox::class)->agency($app);
        $this->assertNotNull($sandboxAgency);
        $this->assertTrue($sandboxAgency->is_sandbox);
        $this->assertSame(40, Listing::acrossAgencies()->where('agency_id', $sandboxAgency->id)->count());
        $this->assertSame(0, Listing::acrossAgencies()->where('agency_id', $sandboxAgency->id)->where('is_sandbox', false)->count());

        // Only the webhooks consumer ever sees sandbox events.
        $consumers = DB::table('outbox_deliveries')->join('outbox_events', 'outbox_events.id', '=', 'outbox_deliveries.outbox_event_id')
            ->where('outbox_events.agency_id', $sandboxAgency->id)->distinct()->pluck('consumer')->all();
        $this->assertSame([], array_diff($consumers, ['webhooks']));

        // Reset brings back the sample data.
        $first = Listing::acrossAgencies()->where('agency_id', $sandboxAgency->id)->where('status', 'active')->orderBy('id')->firstOrFail();
        $first->forceFill(['status' => ListingStatus::Withdrawn])->save();
        $this->actingAs($this->dev)->post(self::PORTAL."/apps/{$app->id}/sandbox/reset")->assertSessionHasNoErrors();
        $this->assertSame(16, Listing::acrossAgencies()->where('agency_id', $sandboxAgency->id)->where('status', 'active')->count());

        // The admin agency list never shows sandboxes.
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->get(self::PLATFORM.'/admin')->assertOk();
        $this->assertSame(1, Agency::query()->where('is_sandbox', false)->count());
    }

    public function test_simulated_events_send_signed_webhooks_to_the_test_inbox(): void
    {
        ['app' => $app] = $this->makeApp();
        $inbox = WebhookTester::inboxUrl($app);
        $this->assertStringStartsWith(self::PORTAL.'/inbox/', $inbox);
        $this->actingAs($this->dev)->put(self::PORTAL."/apps/{$app->id}/webhook", ['webhook_url' => $inbox, 'webhook_events' => ['listing.sold', 'listing.published']])->assertSessionHasNoErrors();
        $this->actingAs($this->dev)->put(self::PORTAL."/apps/{$app->id}/webhook", ['webhook_url' => 'http://insecure.example.com/x', 'webhook_events' => ['listing.sold']])->assertSessionHasErrors('webhook_url');

        $this->actingAs($this->dev)->post(self::PORTAL."/apps/{$app->id}/sandbox/simulate", ['event' => 'listing.sold'])->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $s) => str_contains($s, 'sold for'));
        $requests = app(WebhookTester::class)->inbox($app->refresh());
        $this->assertCount(1, $requests);
        $this->assertSame('listing.sold', $requests[0]['headers']['soldly-event-type']);
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $requests[0]['headers']['soldly-signature'], $m);
        $this->assertTrue(hash_equals(hash_hmac('sha256', $m[1].'.'.$requests[0]['body'], $app->webhook_secret), $m[2]));
        $this->actingAs($this->dev)->getJson(self::PORTAL."/apps/{$app->id}/inbox")->assertOk()->assertJsonCount(1, 'requests');

        // v2 events too (Sprint 13.2): an enquiry in the sandbox reaches the app's webhooks.
        $this->actingAs($this->dev)->put(self::PORTAL."/apps/{$app->id}/webhook", ['webhook_url' => $inbox, 'webhook_events' => ['listing.sold', 'enquiry.received', 'inspection.booked']])->assertSessionHasNoErrors();
        $this->actingAs($this->dev)->post(self::PORTAL."/apps/{$app->id}/sandbox/simulate", ['event' => 'enquiry.received'])->assertSessionHasNoErrors();
        $this->assertSame('enquiry.received', app(WebhookTester::class)->inbox($app)[0]['headers']['soldly-event-type']);
        $this->assertStringContainsString('"enquiry"', app(WebhookTester::class)->inbox($app)[0]['body']);
        DB::table('developer_inbox_requests')->where('developer_app_id', $app->id)->orderByDesc('id')->limit(1)->delete();

        // Anyone with the inbox address can post to it; it keeps the last 50 for a day.
        $this->post($inbox, ['hello' => 'world'])->assertOk();
        $this->assertCount(2, app(WebhookTester::class)->inbox($app));
    }

    public function test_the_tester_sends_any_event_to_an_address_and_shows_the_answer(): void
    {
        ['app' => $app] = $this->makeApp();
        Http::fake(['hooks.example.com/*' => Http::response('nope', 500)]);
        $this->actingAs($this->dev)->post(self::PORTAL."/apps/{$app->id}/tester", ['url' => 'https://hooks.example.com/soldly', 'event' => 'listing.published'])
            ->assertSessionHas('test_result', fn (array $r) => $r['status'] === 500 && str_contains((string) $r['error'], '500') && str_contains($r['body'], '"test": true'));
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->header('Soldly-Signature')[0] ?? '', 't='));
        $this->actingAs($this->dev)->post(self::PORTAL."/apps/{$app->id}/tester", ['url' => 'http://hooks.example.com/x', 'event' => 'ping'])
            ->assertSessionHas('test_result', fn (array $r) => $r['status'] === null && $r['error'] !== null);

        // Try it: the reference calls the API as the sandbox.
        $this->actingAs($this->dev)->postJson(self::PORTAL."/apps/{$app->id}/try", ['path' => '/api/v1/listings'])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('body.data.0.status', 'active');
        $this->actingAs($this->dev)->postJson(self::PORTAL."/apps/{$app->id}/try", ['path' => '/admin'])->assertStatus(422);
    }

    public function test_an_agency_connects_an_app_and_the_app_swaps_the_code_for_tokens(): void
    {
        ['app' => $app, 'secrets' => $secrets] = $this->makeApp(['listings:read', 'listings:sold', 'webhooks']);
        $live = $this->client($app, 'live');
        Listing::factory()->create(['agency_id' => $this->agency->id, 'status' => ListingStatus::Active]);
        ['verifier' => $verifier, 'query' => $query] = $this->authorizeQuery($app);

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query($query))->assertInertia(fn (AssertableInertia $p) => $p->where('problem', fn (string $m) => str_contains($m, 'principal')));
        $this->actingAs($this->principal)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query([...$query, 'redirect_uri' => 'https://evil.example.com/cb']))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('problem', fn (string $m) => str_contains($m, 'hasn’t registered')));
        $this->actingAs($this->principal)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query(array_diff_key($query, ['code_challenge' => 1])))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('problem', fn (string $m) => str_contains($m, 'PKCE')));
        $this->actingAs($this->principal)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query($query))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('developer/authorize')->where('problem', null)->where('developer.name', 'Partner Pty Ltd')->where('developer.overseas', false)->has('scopes', 3)->where('agencies.0.name', 'Harbour Realty'));

        // Declining sends the partner back with an error.
        $this->actingAs($this->principal)->post(self::PLATFORM.'/oauth/authorize', ['approve' => false, 'query' => $query])->assertRedirectContains('error=access_denied');

        // Approving only two of the three scopes.
        $response = $this->actingAs($this->principal)->post(self::PLATFORM.'/oauth/authorize', ['approve' => true, 'query' => $query, 'scopes' => ['listings:read', 'webhooks'], 'agency_id' => $this->agency->id]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $params);
        $code = (string) $params['code'];
        $grant = ApiClient::query()->where('developer_app_id', $app->id)->where('agency_id', $this->agency->id)->sole();
        $this->assertSame(['listings:read', 'webhooks'], $grant->scopes);
        $this->assertSame($this->principal->id, $grant->granted_by);

        $basic = ['PHP_AUTH_USER' => $live->client_id, 'PHP_AUTH_PW' => $secrets['live']];
        $this->post(self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => 'wrong'], [], $basic)->assertStatus(400);
        $tokens = $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => $verifier], [], [], $basic)
            ->assertOk()->assertJsonPath('scope', 'listings:read webhooks')->json();
        $this->withToken($tokens['access_token'])->getJson(self::PLATFORM.'/api/v1/listings')->assertOk()->assertJsonCount(1, 'data');

        // A refresh token works once; using it again (after the one-minute grace for a lost answer, Sprint 63.1)
        // ends every token for this agency.
        $next = $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']], [], [], $basic)->assertOk()->json();
        $this->assertNotSame($tokens['refresh_token'], $next['refresh_token']);
        $this->travel(2)->minutes();
        $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']], [], [], $basic)->assertStatus(400);
        $this->withToken($next['access_token'])->getJson(self::PLATFORM.'/api/v1/listings')->assertStatus(401);

        // The agency sees who made the app and switches it off in one click.
        $this->actingAs($this->principal)->get(self::PLATFORM.'/agency/api')->assertInertia(fn (AssertableInertia $p) => $p->where('clients.0.app.developer', 'Partner Pty Ltd'));
        $this->actingAs($this->principal)->post(self::PLATFORM."/agency/api/{$grant->id}/secret")->assertStatus(422);
        $this->actingAs($this->principal)->post(self::PLATFORM."/agency/api/{$grant->id}/toggle")->assertRedirect();
        $this->assertFalse($grant->refresh()->isActive());
        $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $next['refresh_token']], [], [], $basic)->assertStatus(400);
    }

    public function test_a_code_works_once_and_suspension_ends_access_everywhere(): void
    {
        ['app' => $app, 'secrets' => $secrets] = $this->makeApp();
        ['verifier' => $verifier, 'query' => $query] = $this->authorizeQuery($app);
        $code = $this->approve($app, $query);
        $basic = ['PHP_AUTH_USER' => $this->client($app, 'live')->client_id, 'PHP_AUTH_PW' => $secrets['live']];
        $body = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => $verifier];
        $token = $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', $body, [], [], $basic)->assertOk()->json('access_token');
        $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', $body, [], [], $basic)->assertStatus(400);
        $this->withToken((string) $token)->getJson(self::PLATFORM.'/api/v1/listings')->assertStatus(401);

        // Rolling a secret: the old one keeps working for a day.
        $new = app(DeveloperApps::class)->rollSecret($this->client($app, 'live'), $this->dev);
        $this->assertTrue($this->client($app, 'live')->checkSecret($secrets['live']));
        $this->assertTrue($this->client($app, 'live')->checkSecret($new));
        $this->travel(25)->hours();
        $this->assertFalse($this->client($app, 'live')->checkSecret($secrets['live']));
        $this->travelBack();

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->post(self::PLATFORM."/admin/developer-apps/{$app->id}/suspend", ['suspend' => true, 'reason' => 'Scraping'])->assertSessionHasNoErrors();
        $this->actingAs($this->principal)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query($query))->assertInertia(fn (AssertableInertia $p) => $p->where('problem', fn (string $m) => str_contains($m, 'suspended')));
        $this->postJson(self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $this->client($app, 'sandbox')->client_id, 'client_secret' => 'x'])->assertStatus(401);
    }

    public function test_the_developer_approves_their_own_sandbox_through_the_same_screen(): void
    {
        ['app' => $app, 'secrets' => $secrets] = $this->makeApp();
        ['verifier' => $verifier, 'query' => $query] = $this->authorizeQuery($app, 'sandbox');
        $this->actingAs($this->principal)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query($query))->assertInertia(fn (AssertableInertia $p) => $p->where('problem', fn (string $m) => str_contains($m, 'sandbox')));
        $this->actingAs($this->dev)->get(self::PLATFORM.'/oauth/authorize?'.http_build_query($query))->assertInertia(fn (AssertableInertia $p) => $p->where('sandbox', true)->where('problem', null));
        $response = $this->actingAs($this->dev)->post(self::PLATFORM.'/oauth/authorize', ['approve' => true, 'query' => $query, 'scopes' => $app->scopes]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $params);
        $basic = ['PHP_AUTH_USER' => $this->client($app, 'sandbox')->client_id, 'PHP_AUTH_PW' => $secrets['sandbox']];
        $token = $this->call('POST', self::PLATFORM.'/api/v1/oauth/token', ['grant_type' => 'authorization_code', 'code' => $params['code'], 'redirect_uri' => self::CALLBACK, 'code_verifier' => $verifier], [], [], $basic)
            ->assertOk()->json('access_token');
        $this->assertGreaterThan(0, count((array) $this->withToken((string) $token)->getJson(self::PLATFORM.'/api/v1/listings')->json('data')));
        $this->assertSame(0, ApiClient::query()->where('agency_id', $this->agency->id)->count(), 'the sandbox approval never touches a real agency');
    }
}
