<?php

namespace Tests\Feature\Cells;

use App\Domain\Agency\Models\Agency;
use App\Domain\Cells\HqSync;
use App\Domain\Cells\ListingIndex;
use App\Domain\Cells\ListingIndexConsumer;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Outbox\OutboxEvent;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 49.5: the platform-wide listing index, HQ settings for every cell, figures and Admin → Cells. */
class PlatformViewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.house' => 'homes.soldly.test', 'soldly.domains.storefront_base' => 'stores.soldly.test', 'soldly.domains.platform' => 'localhost', 'cell.id' => null]);
        Storefront::query()->create(['is_house' => true, 'name' => 'SoldSolo Homes', 'slug' => 'house']);
        $harbour = Agency::factory()->create(['name' => 'Harbour Realty']);
        Storefront::query()->create(['agency_id' => $harbour->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        $quiet = Agency::factory()->create();
        Storefront::query()->create(['agency_id' => $quiet->id, 'name' => 'Quiet', 'slug' => 'quiet', 'show_on_main_site' => false]);

        $base = ['price_min' => null, 'price_max' => null, 'status' => ListingStatus::Active, 'listing_type' => ListingType::Sale, 'property_type' => 'house', 'suburb_name' => 'Manly', 'state' => 'NSW', 'postcode' => '2095', 'show_price' => true, 'listed_at' => now()];
        Listing::factory()->create([...$base, 'agency_id' => null, 'seller_id' => User::factory()->create()->id, 'bedrooms' => 3, 'price_min' => 1_500_000, 'price_max' => null, 'listed_at' => now()->subDay()]);
        Listing::factory()->create([...$base, 'agency_id' => $harbour->id, 'bedrooms' => 4, 'price_min' => 2_000_000, 'price_max' => 2_200_000]);
        Listing::factory()->create([...$base, 'agency_id' => $harbour->id, 'suburb_name' => 'Bondi', 'postcode' => '2026', 'bedrooms' => 2, 'price_min' => 900_000, 'price_max' => null, 'listed_at' => now()->subDays(2)]);
        Listing::factory()->create([...$base, 'agency_id' => $quiet->id, 'bedrooms' => 3]); // opted out of the main site
        Listing::factory()->create([...$base, 'agency_id' => $harbour->id, 'status' => ListingStatus::Sold, 'sold_at' => now(), 'bedrooms' => 3]);
    }

    /** @return list<array<string, mixed>> */
    private function results(string $url): array
    {
        return $this->get($url)->assertOk()->viewData('page')['props']['results']['data'];
    }

    public function test_the_main_site_finds_the_same_homes_from_the_platform_wide_index(): void
    {
        $this->artisan('soldly:cells:sync', ['--index' => true])->assertSuccessful();
        foreach (['/buy', '/buy?suburb=Manly', '/buy?beds=3', '/buy?max=1000000', '/buy?min=1800000', '/buy?seller=private', '/buy?seller=agency', '/sold', '/rent'] as $url) {
            config(['cell.global_index' => false]);
            $local = $this->results($url);
            config(['cell.global_index' => true]);
            $this->assertEquals($local, $this->results($url), "{$url} differs between this cell and the index.");
        }
        $this->assertCount(3, $this->results('/buy'));
    }

    public function test_listing_changes_reach_the_index_from_the_outbox(): void
    {
        $listing = Listing::acrossAgencies()->whereNotNull('agency_id')->firstOrFail();
        $event = new OutboxEvent(['aggregate_type' => 'listing', 'aggregate_id' => $listing->id, 'event_type' => 'listing.updated']);
        $consumer = app(ListingIndexConsumer::class);
        $this->assertFalse($consumer->wants($event), 'Off until there are several cells.');

        config(['cell.global_index' => true]);
        $this->assertTrue($consumer->wants($event));
        $consumer->handle($event);
        $this->assertSame('1', app(ListingIndex::class)->cellForPublicId($listing->public_id));

        DB::table('listings')->where('id', $listing->id)->delete();
        $consumer->handle($event);
        $this->assertNull(app(ListingIndex::class)->cellForPublicId($listing->public_id));
    }

    public function test_portal_enquiries_are_routed_to_the_listings_cell(): void
    {
        DB::table('cells')->insert(['id' => '2', 'name' => 'Cell 2', 'internal_url' => 'http://cell2.internal:8080', 'status' => 'active', 'wave' => 2, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('listing_index')->insert(['cell_id' => '2', 'listing_id' => 99, 'public_id' => '01jabcdefghjkmnpqrstvwxyz0', 'listing_type' => 'sale', 'status' => 'active', 'updated_at' => now()]);
        config(['cell.router' => true, 'syndication.domain.webhook_token' => 'tok']);
        Http::fake(['cell2.internal:8080/*' => Http::response(['status' => 'received'], 202)]);

        $this->postJson('http://localhost/webhooks/portals/domain/tok', ['id' => 'e1', 'providerAdId' => '01JABCDEFGHJKMNPQRSTVWXYZ0', 'email' => 'b@buyer.test'])->assertStatus(202);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://cell2.internal:8080/webhooks/portals/domain/tok');
    }

    public function test_hq_settings_go_to_every_cell_signed_and_are_refused_unsigned(): void
    {
        DB::table('cells')->insert(['id' => '2', 'name' => 'Cell 2', 'internal_url' => 'http://cell2.internal:8080', 'status' => 'active', 'wave' => 2, 'created_at' => now(), 'updated_at' => now()]);
        config(['cell.shared_key' => 'secret-key']);
        Http::fake(['cell2.internal:8080/*' => Http::response(['updated' => 3])]);
        $this->artisan('soldly:cells:sync', ['--push' => true])->expectsOutputToContain('Cell 2: updated')->assertSuccessful();
        Http::assertSent(function (Request $r) {
            $tables = json_decode($r->body(), true)['tables'];

            return $r->url() === 'http://cell2.internal:8080/internal/cells/hq' && $r->hasHeader('X-Cell-Signature', HqSync::sign($r->body()))
                && array_keys($tables) === ['platform_settings', 'agency_plans', 'seller_packages'];
        });

        // The receiving side.
        $body = json_encode(['tables' => ['platform_settings' => [['id' => 900, 'key' => 'cells.test', 'value' => '"yes"', 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]], 'users' => [['id' => 1]]]]);
        $this->call('POST', '/internal/cells/hq', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CELL_SIGNATURE' => HqSync::sign((string) $body)], $body)->assertForbidden(); // never in the home cell
        config(['cell.id' => '2']);
        $this->call('POST', '/internal/cells/hq', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CELL_SIGNATURE' => 'wrong'], $body)->assertForbidden();
        $this->call('POST', '/internal/cells/hq', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CELL_SIGNATURE' => HqSync::sign((string) $body)], $body)->assertOk()->assertJson(['updated' => 1]);
        $this->assertDatabaseHas('platform_settings', ['id' => 900, 'key' => 'cells.test']);
    }

    public function test_admin_cells_adds_up_every_cells_figures(): void
    {
        DB::table('cells')->insert(['id' => '2', 'name' => 'Cell 2', 'internal_url' => null, 'status' => 'active', 'wave' => 2, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('platform_metrics')->insert(['day' => now()->toDateString(), 'mrr_cents' => 500_00, 'agencies' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('soldly:cells:sync', ['--figures' => true])->assertSuccessful();
        DB::table('cell_metrics')->insert(['cell_id' => '2', 'day' => now()->toDateString(), 'figures' => json_encode(['mrr_cents' => 250_00, 'agencies' => 2]), 'updated_at' => now()]);

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $page = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/cells')->assertOk()->viewData('page')['props'];
        $this->assertSame(750_00, $page['totals']['mrr_cents']);
        $this->assertSame(5, $page['totals']['agencies']);
        $this->assertCount(2, $page['cells']);
        $this->assertFalse($page['cells'][1]['reachable']);

        $staff = User::factory()->create();
        $this->actingAs($staff)->get('/admin/cells')->assertForbidden();
    }
}
