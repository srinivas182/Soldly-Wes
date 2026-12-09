<?php

namespace Tests\Feature\Api;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Api\ApiClients;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\Webhooks\Notifications\WebhookEndpointPaused;
use App\Domain\Api\Webhooks\WebhookDelivery;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class WebhooksTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $principal;

    private ApiClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.storefront_base' => 'stores.soldly.test']);
        Http::preventStrayRequests();
        Notification::fake();
        $this->app->instance(SafeUrl::class, new SafeUrl(fn (string $host): array => match ($host) {
            'intranet.example.com' => ['10.0.0.5'],
            'nowhere.example.com' => [],
            default => ['93.184.216.34'],
        }));
        $this->agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $this->agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->principal = User::factory()->memberOf($this->agency, AgencyRole::Principal)->create();
        $this->client = app(ApiClients::class)->create($this->agency, 'Coastal Homes', ['listings:read', 'webhooks'], $this->principal)['client'];
    }

    /**
     * @param  list<string>|null  $events
     * @return array{endpoint: WebhookEndpoint, secret: string}
     */
    private function endpoint(?array $events = null): array
    {
        return app(Webhooks::class)->create($this->client, 'https://hooks.example.com/soldly', $events ?? Webhooks::EVENTS, $this->principal);
    }

    private function publish(?Agency $agency = null): Listing
    {
        $listing = Listing::factory()->create([
            'agency_id' => ($agency ?? $this->agency)->id, 'seller_id' => User::factory()->create(['phone' => '0400111222'])->id,
            'status' => ListingStatus::PendingApproval, 'price_mode' => 'exact', 'price_min' => 900000, 'price_max' => null,
        ]);
        $listing->moveTo(ListingStatus::Active);

        return $listing;
    }

    public function test_endpoints_must_be_public_https_addresses_and_need_the_webhooks_permission(): void
    {
        $hooks = app(Webhooks::class);
        foreach (['http://hooks.example.com/x', 'https://10.0.0.5/x', 'https://localhost/x', 'https://hooks.example.com:8443/x', 'https://intranet.example.com/x', 'https://nowhere.example.com/x'] as $url) {
            try {
                $hooks->create($this->client, $url, Webhooks::EVENTS, $this->principal);
                $this->fail("Accepted {$url}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
            }
        }

        $reader = app(ApiClients::class)->create($this->agency, 'Reader', ['listings:read'], $this->principal)['client'];
        $this->expectException(ValidationException::class);
        $hooks->create($reader, 'https://hooks.example.com/x', Webhooks::EVENTS, $this->principal);
    }

    public function test_a_published_listing_is_sent_signed_to_the_partner(): void
    {
        ['secret' => $secret] = $this->endpoint();
        Http::fake(['hooks.example.com/*' => Http::response('', 204)]);

        $listing = $this->publish();

        Http::assertSent(function (HttpRequest $request) use ($secret, $listing) {
            preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $request->header('Soldly-Signature')[0] ?? '', $m);
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://hooks.example.com/soldly'
                && $m !== [] && hash_equals(hash_hmac('sha256', $m[1].'.'.$request->body(), $secret), $m[2])
                && $request->header('Soldly-Event-Id')[0] === $body['id']
                && $body['type'] === 'listing.published'
                && $body['data']['listing']['id'] === $listing->public_id
                && ! str_contains($request->body(), '0400111222');
        });
        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('delivered', $delivery->status);
        $this->assertNotNull($delivery->endpoint?->last_success_at);
    }

    public function test_only_wanted_events_for_the_partners_own_listings_are_sent(): void
    {
        $this->endpoint(['listing.sold']);
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);

        $listing = $this->publish();
        $this->publish(Agency::factory()->create());
        $this->assertSame(0, WebhookDelivery::query()->count());

        $listing->moveTo(ListingStatus::Sold);
        $this->assertSame(['listing.sold'], WebhookDelivery::query()->pluck('event_type')->all());

        app(ApiClients::class)->setStatus($this->client, false, $this->principal);
        $this->assertSame('off', WebhookEndpoint::query()->sole()->status);
    }

    public function test_failures_retry_for_24_hours_then_give_up_and_the_endpoint_pauses_after_3_days(): void
    {
        ['endpoint' => $endpoint] = $this->endpoint();
        $down = true;
        Http::fake(function () use (&$down) {
            return $down ? Http::response('down', 500) : Http::response('', 200);
        });

        $this->publish();
        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame('The partner answered 500.', $delivery->last_error);
        $this->assertEqualsWithDelta(now()->addMinute()->getTimestamp(), $delivery->next_attempt_at?->getTimestamp(), 2);

        $this->artisan('soldly:webhooks:retry')->assertSuccessful(); // not due yet
        $this->assertSame(1, $delivery->fresh()?->attempts);

        $this->travel(2)->minutes();
        $this->artisan('soldly:webhooks:retry');
        $this->assertSame(2, $delivery->fresh()?->attempts);

        $this->travel(25)->hours();
        $this->artisan('soldly:webhooks:retry');
        $this->assertSame('gave_up', $delivery->fresh()?->status);
        $this->assertSame('active', $endpoint->fresh()?->status);
        Notification::assertNothingSent();

        $endpoint->forceFill(['failing_since' => now()->subDays(3)->subMinute()])->save();
        $this->publish();
        $this->assertSame('paused', $endpoint->fresh()?->status);
        Notification::assertSentTo($this->principal, WebhookEndpointPaused::class);

        // Paused endpoints wait; switching back on sends what was missed.
        $down = false;
        $missed = WebhookDelivery::query()->latest('id')->firstOrFail();
        $waiting = $this->publish();
        $this->assertSame(3, WebhookDelivery::query()->count());
        $this->assertSame('pending', WebhookDelivery::query()->latest('id')->firstOrFail()->status);

        app(Webhooks::class)->setActive($endpoint->fresh() ?? $endpoint, true, $this->principal);
        $this->travel(10)->minutes();
        $this->artisan('soldly:webhooks:retry');
        $this->assertSame('delivered', $missed->fresh()?->status);
        $this->assertSame(3, WebhookDelivery::query()->where('status', 'delivered')->count() + 1);
        $this->assertNull($endpoint->fresh()?->failing_since);

        app(Webhooks::class)->replay($delivery->fresh() ?? $delivery);
        $this->assertSame('delivered', $delivery->fresh()?->status);
    }

    public function test_sending_stays_within_the_partners_rate(): void
    {
        $this->endpoint();
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        foreach (range(1, 120) as $i) {
            RateLimiter::hit('webhooks:'.$this->client->id, 60);
        }

        $this->publish();
        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('pending', $delivery->status);
        $this->assertTrue($delivery->next_attempt_at?->isFuture());
        Http::assertNothingSent();
    }

    public function test_agencies_manage_webhooks_from_the_partners_page(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        $this->actingAs($this->principal)->post("/agency/api/{$this->client->id}/webhooks", ['url' => 'https://hooks.example.com/soldly', 'events' => ['listing.published']])
            ->assertRedirect()->assertSessionHas('webhook_secret');
        $endpoint = WebhookEndpoint::query()->sole();
        $this->assertSame(['listing.published'], $endpoint->events);

        $this->actingAs($this->principal)->post("/agency/webhooks/{$endpoint->id}/test")->assertSessionHas('status', 'Test sent. The partner accepted it.');
        $this->actingAs($this->principal)->get('/agency/api')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('clients.0.webhooks.0.url', 'https://hooks.example.com/soldly')
            ->where('clients.0.webhooks.0.deliveries.0.type', 'ping')
            ->missing('clients.0.webhooks.0.secret'));

        $this->actingAs($this->principal)->post("/agency/webhooks/{$endpoint->id}/toggle");
        $this->assertSame('off', $endpoint->fresh()?->status);

        $agent = User::factory()->memberOf($this->agency, AgencyRole::Agent)->create();
        $this->actingAs($agent)->post("/agency/webhooks/{$endpoint->id}/toggle")->assertForbidden();

        $other = Agency::factory()->create();
        $intruder = User::factory()->memberOf($other, AgencyRole::Principal)->create();
        $this->actingAs($intruder)->post("/agency/webhooks/{$endpoint->id}/toggle")->assertNotFound();

        $this->actingAs($this->principal)->delete("/agency/webhooks/{$endpoint->id}");
        $this->assertSame(0, WebhookEndpoint::query()->count());
    }
}
