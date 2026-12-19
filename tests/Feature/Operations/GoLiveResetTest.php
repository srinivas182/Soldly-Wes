<?php

namespace Tests\Feature\Operations;

use App\Console\Commands\GoLiveReset;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The go-live reset (owner, 18 Dec 2026): test data out, head office's set-up kept, once. */
class GoLiveResetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['soldly.domains.platform' => 'soldsolo.com.au', 'soldly.demo.enabled' => false]);
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('media/listings/1/photo.jpg', 'x');
        Storage::disk('public')->put('academy/course.jpg', 'x');

        $this->admin = User::factory()->superAdmin()->withTwoFactor()->create(['email' => 'srini@soldsolo.com.au']);
        User::factory()->superAdmin()->create(['email' => 'admin@soldly.test']); // the demo's admin goes
        $agency = Agency::factory()->create();
        $agent = User::factory()->memberOf($agency, AgencyRole::Agent)->create();
        Listing::factory()->active()->create(['agency_id' => $agency->id, 'lead_agent_id' => $agent->id]);
        $house = Storefront::query()->create(['agency_id' => null, 'is_house' => true, 'name' => 'Soldly Homes', 'slug' => 'homes']);
        $agencyFront = Storefront::query()->create(['agency_id' => $agency->id, 'name' => 'Harbour', 'slug' => 'harbour']);
        DB::table('seller_packages')->insert([
            ['storefront_id' => null, 'slug' => 'hq-test', 'name' => 'HQ test', 'summary' => 'x', 'features' => '[]', 'price_cents' => 69500, 'created_at' => now(), 'updated_at' => now()],
            ['storefront_id' => $agencyFront->id, 'slug' => 'helping-hand', 'name' => 'Helping hand', 'summary' => 'x', 'features' => '[]', 'price_cents' => 99000, 'created_at' => now(), 'updated_at' => now()],
        ]);
        app(Settings::class)->set('gst.rate', 10);
        $this->assertNotNull($house);
    }

    public function test_it_wipes_test_data_and_keeps_head_office_set_up_once(): void
    {
        $this->artisan('soldly:go-live:reset --connection=pgsql --backup=backups/nightly/db-x.dump --confirm=soldsolo.com.au')
            ->expectsOutputToContain('The site is ready to go live')->assertSuccessful();

        $this->assertSame(['srini@soldsolo.com.au'], User::query()->pluck('email')->all());
        $this->assertTrue($this->admin->fresh()?->hasTwoFactorEnabled(), 'Super admins keep their two-step login.');
        $this->assertSame(0, Agency::query()->count());
        $this->assertSame(0, Listing::acrossAgencies()->count());
        $this->assertTrue(DB::table('seller_packages')->where('slug', 'hq-test')->exists(), 'Head office packages stay.');
        $this->assertFalse(DB::table('seller_packages')->where('slug', 'helping-hand')->exists(), 'Agencies\' packages go.');
        $this->assertSame(['homes'], Storefront::query()->pluck('slug')->all());
        $this->assertSame(10, (int) app(Settings::class)->get('gst.rate'));
        $this->assertNotNull(app(Settings::class)->get(GoLiveReset::DONE));
        Storage::disk('local')->assertMissing('media/listings/1/photo.jpg');
        Storage::disk('public')->assertExists('academy/course.jpg');

        $this->artisan('soldly:go-live:reset --connection=pgsql --backup=x --confirm=soldsolo.com.au')->expectsOutputToContain('only runs once')->assertFailed();
    }

    public function test_it_changes_nothing_without_a_backup_or_the_typed_address_or_with_demo_mode_on(): void
    {
        $this->artisan('soldly:go-live:reset --connection=pgsql --confirm=soldsolo.com.au')->expectsOutputToContain('Take a backup first')->assertFailed();
        $this->artisan('soldly:go-live:reset --connection=pgsql --backup=x --confirm=soldly.test')->expectsOutputToContain('Not confirmed')->assertFailed();

        config(['soldly.demo.enabled' => true]);
        $this->artisan('soldly:go-live:reset --connection=pgsql --backup=x --confirm=soldsolo.com.au')->expectsOutputToContain('Demo mode is on')->assertFailed();

        $this->assertSame(1, Agency::query()->count());
        $this->assertNull(app(Settings::class)->get(GoLiveReset::DONE));
    }

    public function test_it_refuses_when_no_head_office_sign_in_would_be_left(): void
    {
        $this->admin->forceFill(['email' => 'srini@soldly.test'])->save();

        $this->artisan('soldly:go-live:reset --connection=pgsql --backup=x --confirm=soldsolo.com.au')->expectsOutputToContain('nobody could sign in')->assertFailed();
        $this->assertSame(1, Agency::query()->count());
    }
}
