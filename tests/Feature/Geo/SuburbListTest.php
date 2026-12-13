<?php

namespace Tests\Feature\Geo;

use App\Domain\Demo\Demo;
use App\Domain\Geo\Jobs\RefreshSuburbList;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\SuburbList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 29.9: every Australian suburb loaded by default, an HQ page and a Refresh button. */
class SuburbListTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = 'https://www.matthewproctor.com/Content/postcodes/australian_postcodes.csv';

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'soldly.domains.platform' => 'localhost', 'soldly.suburbs.source_url' => self::SOURCE]);
    }

    /** The public list's shape: id, postcode, locality, state, long, lat, type and more. */
    private function list(): string
    {
        return implode("\n", [
            'id,postcode,locality,state,long,lat,dc,type,status',
            '1,2095,MANLY,NSW,151.2858,-33.7969,,Delivery Area,',
            '2,4179,MANLY,QLD,153.1880,-27.4550,,Delivery Area,',
            '3,2095,MANLY,NSW,151.2858,-33.7969,,Delivery Area,', // repeated in the list
            '4,1655,MANLY,NSW,0,0,,Post Office Boxes,',
            '5,2001,SYDNEY,NSW,151.2,-33.8,,LVR,',
            '6,0800,DARWIN,NT,130.8418,-12.4628,,,',
            '7,3182,ST. KILDA,VIC,144.98,-37.86,,Delivery Area,',
        ])."\n";
    }

    public function test_refresh_loads_suburbs_skips_post_office_boxes_and_never_deletes(): void
    {
        $kept = Suburb::query()->create(['name' => 'Northbank', 'postcode' => '4000', 'state' => 'QLD']); // a demo suburb in use
        Suburb::query()->create(['name' => 'St Kilda', 'postcode' => '3182', 'state' => 'VIC']); // same web address as "St. Kilda"
        Http::fake([self::SOURCE => Http::response($this->list())]);

        $result = app(SuburbList::class)->refresh();

        $this->assertSame(['added' => 3, 'updated' => 0, 'skipped' => 2, 'total' => 5], $result);
        $this->assertTrue(Suburb::query()->whereKey($kept->id)->exists());
        $this->assertSame(1, Suburb::query()->where('slug', 'manly-nsw-2095')->count());
        $this->assertSame('Manly QLD 4179', Suburb::query()->where('slug', 'manly-qld-4179')->sole()->label());
        $this->assertFalse(Suburb::query()->where('postcode', '1655')->exists());
        $this->assertFalse(Suburb::query()->where('name', 'Sydney')->exists());
        $this->assertSame('0800', Suburb::query()->where('name', 'Darwin')->value('postcode'));
        if (DB::getDriverName() === 'pgsql' && DB::getSchemaBuilder()->hasColumn('suburbs', 'location')) {
            $this->assertNotNull(DB::table('suburbs')->where('slug', 'manly-nsw-2095')->value('location'));
        }

        // Again: nothing new, the same suburbs updated.
        $again = app(SuburbList::class)->refresh();
        $this->assertSame(0, $again['added']);
        $this->assertSame(5, $again['total']);
        $this->assertTrue(app(SuburbList::class)->status()['last']['ok']);
    }

    public function test_a_failed_download_is_recorded_and_the_suburbs_stay(): void
    {
        Suburb::query()->create(['name' => 'Northbank', 'postcode' => '4000', 'state' => 'QLD']);
        Http::fake([self::SOURCE => Http::response('Not here', 404)]);

        $this->artisan('soldly:suburbs:refresh')->expectsOutputToContain('was not refreshed')->assertFailed();
        $this->assertSame(1, Suburb::query()->count());
        $last = app(SuburbList::class)->status()['last'];
        $this->assertFalse($last['ok']);
        $this->assertStringContainsString('HTTP 404', (string) $last['error']);

        // On deploy a failure never stops the deploy.
        $this->artisan('soldly:suburbs:refresh --if-short')->assertSuccessful();
    }

    public function test_on_deploy_it_only_loads_when_the_list_is_short(): void
    {
        Http::fake([self::SOURCE => Http::response($this->list())]);
        $this->artisan('soldly:suburbs:refresh --if-short')->expectsOutputToContain('Suburbs loaded: 4 new')->assertSuccessful();

        $rows = [];
        foreach (range(1, SuburbList::FULL_LIST) as $i) {
            $rows[] = ['name' => "Place {$i}", 'postcode' => '2000', 'state' => 'NSW', 'slug' => "place-{$i}-nsw-2000", 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            Suburb::query()->insert($chunk);
        }
        Http::fake(fn () => throw new \RuntimeException('should not download'));
        $this->artisan('soldly:suburbs:refresh --if-short')->expectsOutputToContain('already loaded')->assertSuccessful();
    }

    public function test_hq_sees_the_list_and_only_a_super_admin_can_refresh_it(): void
    {
        Suburb::query()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
        Suburb::query()->create(['name' => 'Seaview', 'postcode' => '4561', 'state' => 'QLD']);
        Queue::fake();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $support = User::factory()->support()->withTwoFactor()->create();

        $this->actingAs($support)->get('/admin/suburbs?q=2095')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/suburbs')
            ->where('status.total', 2)
            ->where('status.by_state', ['NSW' => 1, 'QLD' => 1])
            ->where('suburbs.total', 1)
            ->where('suburbs.data.0.name', 'Manly')
            ->where('canRefresh', false));
        $this->actingAs($support)->post('/admin/suburbs/refresh')->assertForbidden();
        Queue::assertNothingPushed();

        $this->actingAs($admin)->post('/admin/suburbs/refresh')->assertSessionHas('status', 'suburbs-refreshing');
        Queue::assertPushed(RefreshSuburbList::class);
    }

    public function test_the_demo_site_may_download_the_list(): void
    {
        $this->assertTrue(Demo::mayReach('GET', 'www.matthewproctor.com'));
        $this->assertFalse(Demo::mayReach('POST', 'www.matthewproctor.com'));
    }
}
