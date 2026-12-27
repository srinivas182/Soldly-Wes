<?php

namespace Tests\Feature\Sre;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Sre\SreConnect;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 63.2: socialrealestate.ai in the agency and agent back offices. */
class SreConnectionPageTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private User $sam;

    private User $kim;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'sre.connect_url' => 'https://sre.test/crm/soldly/connect']);
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34']));
        Http::fake(['https://sre.test/*' => Http::response('', 202)]);
        $this->seed(PortalSeeder::class);
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty', 'licence_verified_at' => now()]);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->withTwoFactor()->create(['name' => 'Jess Principal']);
        $this->sam = User::factory()->memberOf($this->agency, AgencyRole::Agent)->withTwoFactor()->create(['name' => 'Sam Agent']);
        $this->kim = User::factory()->memberOf($this->agency, AgencyRole::Agent)->withTwoFactor()->create(['name' => 'Kim Agent']);
    }

    private function install(): void
    {
        app(SreConnect::class)->install(User::factory()->superAdmin()->create(), ['https://sre.test/crm/soldly/back'], 'https://sre.test/soldly/news');
    }

    private function grant(?User $agent = null): ApiClient
    {
        $app = app(SreConnect::class)->app() ?? throw new \RuntimeException('install first');

        return app(DeveloperApps::class)->grant($this->agency, $app, SreConnect::SCOPES, $agent ?? $this->principal, $agent);
    }

    public function test_before_it_is_switched_on_the_page_says_so(): void
    {
        $this->actingAs($this->principal)->get('/agency/connect-socialrealestate')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('sre-connection')->where('configured', false));
    }

    public function test_not_connected_shows_the_steps_with_a_button_to_sre_and_the_feed_option(): void
    {
        $this->install();

        $this->actingAs($this->principal)->get('/agency/connect-socialrealestate')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('sre-connection')->where('area', 'agency')->where('configured', true)
                ->where('connections', [])->where('canManage', true)->where('feedsUrl', '/agency/feeds')
                ->where('connectUrl', 'https://sre.test/crm/soldly/connect?who=agency&from=soldly'));

        $this->actingAs($this->sam)->get('/agent/connect-socialrealestate')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('area', 'agent')->where('agencyConnected', false)
                ->where('connectUrl', 'https://sre.test/crm/soldly/connect?who=agent&from=soldly'));
    }

    public function test_connected_from_sre_shows_connected_on_both_back_offices(): void
    {
        $this->install();
        $agency = $this->grant();
        $mine = $this->grant($this->sam);

        $this->actingAs($this->principal)->get('/agency/connect-socialrealestate')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('connections', 2)
                ->where('connections.0.type', 'agency')->where('connections.0.name', 'Harbour Realty')->where('connections.0.connection_id', $agency->client_id)->where('connections.0.connected_by', 'Jess Principal')
                ->where('connections.0.can_change', true)
                ->where('connections.1.type', 'agent')->where('connections.1.name', 'Sam Agent'));

        // Sam sees only his own connection; Kim sees that the agency already shares hers.
        $this->actingAs($this->sam)->get('/agent/connect-socialrealestate')
            ->assertInertia(fn (AssertableInertia $p) => $p->has('connections', 1)->where('connections.0.id', $mine->id)->where('agencyConnected', true));
        $this->actingAs($this->kim)->get('/agent/connect-socialrealestate')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('connections', [])->where('agencyConnected', true));
        $this->assertNotNull($agency->id);
    }

    public function test_send_everything_again_and_disconnect_follow_who_may_change_it(): void
    {
        $this->install();
        $agency = $this->grant();
        $mine = $this->grant($this->sam);

        // An agent can't touch the agency's connection or another agent's.
        $this->actingAs($this->kim)->post("/agent/connect-socialrealestate/{$agency->id}/resync")->assertForbidden();
        $this->actingAs($this->kim)->delete("/agent/connect-socialrealestate/{$mine->id}")->assertForbidden();

        $this->actingAs($this->sam)->post("/agent/connect-socialrealestate/{$mine->id}/resync")->assertRedirect()->assertSessionHas('status');
        $this->assertTrue(WebhookDelivery::query()->where('event_type', 'connection.resync_requested')->exists());

        $this->actingAs($this->principal)->delete("/agency/connect-socialrealestate/{$agency->id}")->assertRedirect();
        $this->assertSame('disabled', $agency->fresh()?->status);
        $this->assertTrue(WebhookDelivery::query()->where('event_type', 'connection.revoked')->exists());

        // Another agency's connection is never found.
        $other = Agency::factory()->create();
        $foreign = app(DeveloperApps::class)->grant($other, app(SreConnect::class)->app() ?? throw new \RuntimeException, SreConnect::SCOPES, $this->principal);
        $this->actingAs($this->principal)->delete("/agency/connect-socialrealestate/{$foreign->id}")->assertNotFound();
    }
}
