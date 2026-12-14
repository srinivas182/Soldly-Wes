<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Api\ApiListings;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Sre\Notifications\SreAccountInvite;
use App\Domain\Sre\SreMembership;
use App\Domain\Sre\SreMemberships;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 31.3: socialrealestate.ai accounts for agents, created only with their consent. */
class SreAgentAccountsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test', 'sre.accounts_driver' => 'stub',
            'sre.base_url' => 'https://sre.test', 'sre.client_secret' => 'sre-secret', 'sre.events_secret' => 'events-secret', 'sre.webhook_url' => 'https://sre.test/api/partner/v1/soldly/events',
        ]);
        Notification::fake();
        $this->seed(PortalSeeder::class);
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        Http::fake(['sre.test/api/partner/v1/soldly/*' => Http::response('', 202)]);
        $this->artisan('soldly:sre:install')->assertSuccessful();

        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'sre_feed' => true]);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create(['name' => 'Pat Principal']);
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create(['name' => 'Alex Agent', 'email' => 'alex@harbour.test']);
        AgentProfile::query()->withoutGlobalScopes()->create([
            'agency_id' => $this->agency->id, 'user_id' => $this->agent->id, 'slug' => 'alex', 'phone' => '0412 345 678', 'licence_number' => '20012345', 'licence_state' => 'NSW',
        ]);
    }

    private function listing(?User $lead = null): Listing
    {
        return Listing::factory()->create([
            'agency_id' => $this->agency->id, 'seller_id' => null, 'lead_agent_id' => ($lead ?? $this->agent)->id, 'status' => ListingStatus::Active,
            'category' => PropertyCategory::Residential, 'property_type' => 'house', 'street_number' => '4', 'street_name' => 'Pine Lane',
            'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095',
        ]);
    }

    public function test_the_lead_agent_is_asked_with_exactly_what_would_be_shared(): void
    {
        $listing = $this->listing();

        $this->actingAs($this->agent)->get("/agent/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sreAccount.mine', true)
            ->where('sreAccount.connected', false)
            ->where('sreAccount.details.email', 'alex@harbour.test')
            ->where('sreAccount.details.phone', '0412 345 678')
            ->where('sreAccount.details.licence', '20012345 NSW')
            ->where('sreAccount.details.agency', 'Harbour Realty'));

        $this->actingAs($this->principal)->get("/agency/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sreAccount.mine', false)->where('sreAccount.agent', 'Alex Agent'));
        $this->assertSame(0, SreMembership::query()->count()); // nothing sent before a yes
    }

    public function test_the_account_is_created_only_after_the_agent_agrees(): void
    {
        $listing = $this->listing();
        $this->actingAs($this->agent)->post('/agent/socialrealestate/account', [])->assertSessionHasErrors(['agree']);
        $this->assertSame(0, SreMembership::query()->count());

        $this->actingAs($this->agent)->post('/agent/socialrealestate/account', ['agree' => true])->assertSessionHasNoErrors();
        $membership = SreMembership::query()->sole();
        $this->assertSame($this->agent->id, $membership->user_id);
        $this->assertTrue($membership->created_by_soldly);
        $this->assertNotNull($membership->consented_at);
        $this->assertSame(['name', 'email', 'phone', 'licence', 'agency'], $membership->shared);
        $this->assertSame($membership->id, app(SreMemberships::class)->memberFor($listing)?->id);

        // socialrealestate.ai can now read the listings the agent leads.
        $client = SreMemberships::apiClient();
        $this->assertNotNull($client);
        $this->assertTrue(app(ApiListings::class)->scope($client)->whereKey($listing->id)->exists());

        $this->actingAs($this->agent)->get("/agent/listings/{$listing->public_id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('sreAccount', null));
        $this->actingAs($this->agent)->post('/agent/socialrealestate/account', ['agree' => true])->assertSessionHasErrors(['sre']);
    }

    public function test_the_real_api_gets_the_label_and_profile_changes_follow(): void
    {
        config(['sre.accounts_driver' => 'api']);
        Http::fake([
            'sre.test/oauth/token' => Http::response(['access_token' => 'server-token', 'expires_in' => 3600]),
            'sre.test/api/partner/v1/accounts/acc_9' => Http::response([], 200),
            'sre.test/api/partner/v1/accounts' => Http::response(['account_id' => 'acc_9', 'name' => 'Alex Agent', 'plan' => ['code' => 'agent', 'name' => 'Agent', 'paid' => true, 'status' => 'active']], 201),
        ]);
        $this->actingAs($this->agent)->post('/agent/socialrealestate/account', ['agree' => true])->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/partner/v1/accounts')
            && $r['label'] === Brand::name().' agent' && $r['email'] === 'alex@harbour.test' && $r['licence'] === '20012345 NSW');

        AgentProfile::query()->withoutGlobalScopes()->where('user_id', $this->agent->id)->firstOrFail()->update(['phone' => '0499 000 111']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/accounts/acc_9') && $r['phone'] === '0499 000 111');
    }

    public function test_an_existing_sre_account_is_explained(): void
    {
        config(['sre.accounts_driver' => 'api']);
        Http::fake([
            'sre.test/oauth/token' => Http::response(['access_token' => 'server-token', 'expires_in' => 3600]),
            'sre.test/api/partner/v1/accounts' => Http::response([], 409),
        ]);
        $this->actingAs($this->agent)->post('/agent/socialrealestate/account', ['agree' => true])
            ->assertSessionHasErrors(['sre' => 'There is already a socialrealestate.ai account with this email. Connect it instead.']);
    }

    public function test_agents_disconnect_and_principals_invite(): void
    {
        $this->actingAs($this->agent)->get('/agent/socialrealestate')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('areas/agent/sre')->where('sre.connected', false));
        $this->actingAs($this->agent)->post('/agent/socialrealestate/account', ['agree' => true]);
        $this->actingAs($this->agent)->delete('/agent/socialrealestate/account')->assertRedirect();
        $this->assertSame(0, SreMembership::query()->count());

        $this->actingAs($this->agent)->post('/agency/socialrealestate/invite')->assertForbidden();
        $this->actingAs($this->principal)->get('/agency/portals')->assertInertia(fn (AssertableInertia $page) => $page->where('sreInvite', true));
        $this->actingAs($this->principal)->post('/agency/socialrealestate/invite')->assertSessionHas('status', 'Invited 1 agent. Each one agrees for themselves.');
        Notification::assertSentTo($this->agent, SreAccountInvite::class);
        Notification::assertNotSentTo($this->principal, SreAccountInvite::class);
    }
}
