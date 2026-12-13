<?php

namespace Tests\Feature\Admin;

use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Integrations\IntegrationSettings;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Sre\Notifications\SreConnectionFailing;
use App\Domain\Sre\SreHealth;
use App\Domain\Sre\SreMemberships;
use App\Models\User;
use Database\Seeders\PortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.8: socialrealestate.ai in Admin › Integrations, its Test button and the failure alert. */
class SreIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.demo.enabled' => false, 'sre.client_secret' => null, 'sre.base_url' => 'https://socialrealestate.ai']);
        IntegrationSettings::apply(app('config'));
        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => ['93.184.216.34'])); // a public address, without DNS
    }

    private function confirmed(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_the_card_saves_the_keys_and_the_test_explains_what_is_missing(): void
    {
        Http::fake(['socialrealestate.ai/oauth/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600])]);
        $this->confirmed()->get('/admin/integrations/sre')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('integration.name', 'socialrealestate.ai')->where('integration.has_test', true));

        $this->confirmed()->put('/admin/integrations/sre', ['base_url' => 'https://socialrealestate.ai', 'client_id' => 'soldly', 'client_secret' => 'sre-secret-123456', 'events_secret' => 'events-secret-123456'])
            ->assertSessionHasNoErrors();
        $this->assertSame('sre-secret-123456', config('sre.client_secret'));

        // Signed in, but SRE has no access to SoldSolo's listings yet.
        $this->confirmed()->post('/admin/integrations/sre/test')->assertSessionHas('status', fn ($s) => str_contains((string) $s, 'Signed in to socialrealestate.ai') && str_contains((string) $s, 'soldly:sre:install'));

        $this->seed(PortalSeeder::class);
        Artisan::call('soldly:sre:install');
        DB::table('partner_inbound_events')->insert(['partner' => 'sre', 'event_id' => 'evt_1', 'type' => 'listing.stats', 'created_at' => now()]);
        $this->confirmed()->post('/admin/integrations/sre/test')->assertSessionHas('status', fn ($s) => str_starts_with((string) $s, 'Test passed.') && str_contains((string) $s, '0 delivered, 0 failed') && str_contains((string) $s, 'Last event from socialrealestate.ai'));
    }

    public function test_a_failed_sign_in_is_reported(): void
    {
        config(['sre.client_secret' => 'wrong']);
        Http::fake(['socialrealestate.ai/oauth/token' => Http::response(['error' => 'invalid_client'], 401)]);

        $this->confirmed()->post('/admin/integrations/sre/test')->assertSessionHas('status', fn ($s) => str_contains((string) $s, 'Could not sign in to socialrealestate.ai'));
    }

    public function test_super_admins_hear_once_a_day_while_updates_keep_failing(): void
    {
        Notification::fake();
        $this->seed(PortalSeeder::class);
        Artisan::call('soldly:sre:install');
        $endpoint = WebhookEndpoint::query()->where('api_client_id', SreMemberships::apiClient()?->id)->sole();
        $health = app(SreHealth::class);

        $this->assertFalse($health->alertIfFailing());
        $endpoint->forceFill(['failing_since' => now()->subMinutes(30)])->save();
        $this->assertFalse($health->alertIfFailing()); // not yet an hour

        $endpoint->forceFill(['failing_since' => now()->subHours(2)])->save();
        $this->assertTrue($health->alertIfFailing());
        $this->assertFalse($health->alertIfFailing()); // once a day
        Notification::assertSentTo($this->admin, SreConnectionFailing::class);
    }
}
