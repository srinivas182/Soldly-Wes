<?php

namespace Tests\Feature\AgentTools;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Api\ApiClients;
use App\Domain\Marketing\Showcase\FeatureCatalogue;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 38.2: HQ switches the copilot, CRM sync, project stock and the API per plan. */
class PlanFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Notification::fake();
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
    }

    /** The agency has no subscription, so its plan is "none". */
    private function leaveOut(string ...$features): void
    {
        app(Settings::class)->set('agent_tools.off_by_plan', ['none' => $features]);
        Cache::flush();
    }

    public function test_everything_is_on_until_hq_leaves_it_out(): void
    {
        $this->actingAs($this->principal)->get('/agency/crm')->assertOk();
        $this->actingAs($this->principal)->get('/agency/api')->assertOk();
        $this->actingAs($this->principal)->getJson('/agency/copilot')->assertOk();
        $this->actingAs($this->agent)->get('/agent/projects')->assertOk();
    }

    public function test_features_left_out_of_the_plan_are_refused(): void
    {
        $this->leaveOut('copilot', 'crm', 'projects', 'api');

        $this->actingAs($this->principal)->get('/agency/crm')->assertForbidden();
        $this->actingAs($this->principal)->get('/agency/api')->assertForbidden();
        $this->actingAs($this->principal)->getJson('/agency/copilot')->assertForbidden();
        $this->actingAs($this->agent)->get('/agent/projects')->assertForbidden();

        $this->actingAs($this->principal)->get('/agency/portals')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.toolsOff', fn ($off) => collect($off)->intersect(['copilot', 'crm', 'projects', 'api'])->count() === 4));
    }

    public function test_api_keys_stop_working_when_the_plan_leaves_the_api_out(): void
    {
        ['client' => $client, 'secret' => $secret] = app(ApiClients::class)->create($this->agency, 'Coastal Homes', ['listings:read'], $this->principal);
        $token = (string) $this->postJson('/api/v1/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $client->client_id, 'client_secret' => $secret])->json('access_token');
        $this->withToken($token)->getJson('/api/v1/listings')->assertOk();

        $this->leaveOut('api');

        $this->withToken($token)->getJson('/api/v1/listings')->assertForbidden();
    }

    public function test_the_agency_cannot_switch_on_what_the_plan_leaves_out(): void
    {
        $this->leaveOut('ads');
        app(AgentTools::class)->set($this->agency, null, 'ads', true, $this->principal);

        $this->assertFalse(app(AgentTools::class)->enabled($this->agency->id, $this->agent->id, 'ads'));
    }

    public function test_hq_saves_the_switches_and_the_plan_table_follows_them(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->put('/admin/agent-tools/defaults', ['off_by_plan' => ['starter' => ['copilot', 'api']]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['starter' => ['copilot', 'api']], app(Settings::class)->get('agent_tools.off_by_plan'));
        $rows = collect(FeatureCatalogue::comparison(['starter', 'pro'], ['starter' => ['copilot', 'api']]))->keyBy('title');
        $this->assertSame(['starter' => false, 'pro' => true], $rows['Ask SoldSolo']['plans']);
        $this->assertSame(['starter' => false, 'pro' => true], $rows['API and webhooks']['plans']);
        $this->assertSame(['starter' => true, 'pro' => true], $rows['Two-way CRM sync']['plans']);
    }
}
