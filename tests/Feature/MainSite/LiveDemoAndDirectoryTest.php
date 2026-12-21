<?php

namespace Tests\Feature\MainSite;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Showcase\LiveDemo;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 52.4: "Schedule a live demo" on HQ's booking page, and "Find a Soldly agency" from 10 listed agencies. */
class LiveDemoAndDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
    }

    public function test_book_a_demo_opens_hqs_booking_page_once_set(): void
    {
        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $page) => $page->where('brand.demoUrl', '/demo'));

        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        $this->actingAs($admin)->put('/admin/pricing/live-demo', ['url' => 'http://calendly.com/soldly'])->assertSessionHasErrors('url');
        $this->actingAs($admin)->put('/admin/pricing/live-demo', ['url' => 'https://api.leadconnectorhq.com/widget/booking/abc'])
            ->assertSessionHas('status', 'live-demo-saved');
        $this->actingAs($admin)->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page->where('liveDemoUrl', 'https://api.leadconnectorhq.com/widget/booking/abc'));

        auth()->logout();
        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $page) => $page->where('brand.demoUrl', 'https://api.leadconnectorhq.com/widget/booking/abc'));

        $this->actingAs($admin)->put('/admin/pricing/live-demo', ['url' => '']);
        $this->assertSame('/demo', app(LiveDemo::class)->url());
    }

    public function test_only_hq_sets_the_booking_page(): void
    {
        $this->actingAs(User::factory()->create())->put('/admin/pricing/live-demo', ['url' => 'https://calendly.com/x'])->assertForbidden();
        $this->assertNull(app(LiveDemo::class)->bookingUrl());
    }

    public function test_find_a_soldly_agency_is_shared_with_pages_only_from_ten_agencies(): void
    {
        $this->assertFalse(HandleInertiaRequests::brand()['directoryOpen']);
        foreach (range(1, AgentDirectory::OPEN_AT) as $i) {
            $agency = Agency::factory()->create(['status' => 'active']);
            Storefront::query()->create(['agency_id' => $agency->id, 'name' => "Agency {$i}", 'slug' => "agency-{$i}", 'show_on_main_site' => true, 'status' => 'active']);
        }
        Cache::forget('directory:agency-count');
        $this->assertTrue(HandleInertiaRequests::brand()['directoryOpen']);
    }
}
