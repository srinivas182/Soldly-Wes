<?php

namespace Tests\Feature\Cells;

use App\Domain\Agency\Models\Agency;
use App\Domain\Cells\Directory;
use App\Domain\Storefront\Domains\StorefrontDomain;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Middleware\RouteToCell;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 49.3: the cell directory and the router. */
class DirectoryAndRouterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.platform' => 'soldsolo.test', 'soldly.domains.storefront_base' => 'stores.soldsolo.test', 'cell.id' => null]);
    }

    private function secondCell(): void
    {
        DB::table('cells')->insert(['id' => '2', 'name' => 'Cell 2', 'internal_url' => 'http://cell2.internal:8080', 'status' => 'active', 'wave' => 2, 'created_at' => now(), 'updated_at' => now()]);
        config(['cell.router' => true]);
    }

    public function test_the_directory_follows_people_agencies_and_site_addresses(): void
    {
        $directory = app(Directory::class);
        $user = User::factory()->create(['email' => 'Pat@Example.test']);
        $this->assertSame(['1'], $directory->cellsForEmail('pat@example.test'));
        $user->update(['email' => 'pat@new.test']);
        $this->assertSame([], $directory->cellsForEmail('pat@example.test'));
        $this->assertSame(['1'], $directory->cellsForEmail('pat@new.test'));

        $agency = Agency::factory()->create(['name' => 'Harbour Realty']);
        $this->assertDatabaseHas('cell_agencies', ['cell_id' => '1', 'agency_id' => $agency->id, 'name' => 'Harbour Realty']);

        $store = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $this->assertSame('1', $directory->cellForHost('harbour.stores.soldsolo.test'));
        $store->update(['slug' => 'harbour-realty']);
        $this->assertNull($directory->cellForHost('harbour.stores.soldsolo.test'));
        $this->assertSame('1', $directory->cellForHost('Harbour-Realty.stores.soldsolo.test'));

        $domain = StorefrontDomain::query()->forceCreate(['storefront_id' => $store->id, 'host' => 'harbourrealty.com.au', 'kind' => 'bare', 'token' => 'tok', 'status' => 'waiting']);
        $this->assertNull($directory->cellForHost('harbourrealty.com.au'), 'Only live domains are routed.');
        $domain->update(['status' => 'active']);
        $this->assertSame('1', $directory->cellForHost('harbourrealty.com.au'));
        $this->assertSame('1', $directory->cellForHost('www.harbourrealty.com.au'), 'www falls back to the bare domain.');

        DB::table('cell_people')->delete();
        DB::table('cell_hosts')->insert(['host' => 'stale.example', 'cell_id' => '1', 'kind' => 'domain', 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('soldly:cells:directory-sync')->assertSuccessful();
        $this->assertSame(['1'], $directory->cellsForEmail('pat@new.test'));
        $this->assertDatabaseMissing('cell_hosts', ['host' => 'stale.example']);
    }

    public function test_with_the_router_off_or_one_cell_nothing_is_routed(): void
    {
        DB::table('cell_hosts')->insert(['host' => 'other.example', 'cell_id' => '2', 'kind' => 'domain', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake();
        $this->get('http://other.example/')->assertCookieMissing('soldly_cell');
        config(['cell.router' => true]); // on, but cell 2 has no address
        $this->get('http://other.example/')->assertCookieMissing('soldly_cell');
        Http::assertNothingSent();
    }

    public function test_visitors_of_another_cells_site_get_its_cookie_and_come_back(): void
    {
        $this->secondCell();
        DB::table('cell_hosts')->insert(['host' => 'harbour.stores.soldsolo.test', 'cell_id' => '2', 'kind' => 'storefront', 'created_at' => now(), 'updated_at' => now()]);

        $this->get('http://harbour.stores.soldsolo.test/listings?page=2')
            ->assertRedirect('http://harbour.stores.soldsolo.test/listings?page=2')
            ->assertPlainCookie('soldly_cell', '2');
    }

    public function test_sign_in_finds_the_persons_cell(): void
    {
        $this->secondCell();
        DB::table('cell_people')->insert(['email_hash' => Directory::emailHash('agent@cell2.test'), 'cell_id' => '2', 'updated_at' => now()]);

        $this->post('http://soldsolo.test/login', ['email' => 'Agent@cell2.test', 'password' => 'x'])
            ->assertStatus(303)->assertRedirect('http://soldsolo.test/login?email=Agent%40cell2.test')->assertPlainCookie('soldly_cell', '2');
    }

    public function test_webhooks_and_api_calls_are_passed_to_their_cell_unchanged(): void
    {
        $this->secondCell();
        Http::fake(['cell2.internal:8080/*' => Http::response('{"received":true}', 200, ['Content-Type' => 'application/json'])]);
        $payload = json_encode(['type' => 'invoice.paid', 'data' => ['object' => ['subscription_details' => ['metadata' => ['cell' => '2']]]]]);

        $this->call('POST', 'http://soldsolo.test/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't=1,v1=abc'], $payload)
            ->assertOk()->assertExactJson(['received' => true]);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://cell2.internal:8080/webhooks/stripe'
            && $r->body() === $payload && $r->hasHeader('stripe-signature', 't=1,v1=abc')
            && $r->hasHeader('Host', 'soldsolo.test') && $r->hasHeader(RouteToCell::ROUTED_HEADER, '1'));

        $this->withHeader('Authorization', 'Bearer c2.'.str_repeat('a', 64))->getJson('http://soldsolo.test/api/v2/listings')->assertOk();
        Http::assertSent(fn (Request $r) => $r->url() === 'http://cell2.internal:8080/api/v2/listings');

        $this->post('http://soldsolo.test/webhooks/twilio/status?cell=2', ['MessageSid' => 'SM1'])->assertOk();
        Http::assertSent(fn (Request $r) => $r->url() === 'http://cell2.internal:8080/webhooks/twilio/status?cell=2');
        Http::assertSentCount(3);

        // Already routed once: served here, never sent round again.
        $this->withHeader(RouteToCell::ROUTED_HEADER, '1')->post('http://soldsolo.test/webhooks/twilio/status?cell=2', [])->assertStatus(403);
        Http::assertSentCount(3);
    }

    public function test_an_unreachable_cell_asks_the_sender_to_retry(): void
    {
        $this->secondCell();
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->post('http://soldsolo.test/webhooks/twilio/status?cell=2', [])->assertStatus(503)->assertHeader('Retry-After', '30');
    }

    public function test_the_shared_edge_may_get_certificates_for_other_cells_domains(): void
    {
        config(['soldly.domains.tls_ask_key' => 'k']);
        DB::table('cell_hosts')->insert(['host' => 'cell2agency.com.au', 'cell_id' => '2', 'kind' => 'domain', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/internal/tls/allow?key=k&domain=cell2agency.com.au')->assertNotFound();
        config(['cell.router' => true]);
        $this->get('/internal/tls/allow?key=k&domain=cell2agency.com.au')->assertOk();
        $this->get('/internal/tls/allow?key=k&domain=unknown.example')->assertNotFound();
    }

    public function test_the_edge_map_lists_other_cells(): void
    {
        $this->secondCell();
        $this->artisan('soldly:cells:edge-map')->expectsOutputToContain("\t2 cell2.internal:8080")->assertSuccessful();
    }
}
