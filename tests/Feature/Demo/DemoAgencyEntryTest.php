<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\DemoAccounts;
use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Demo\DemoAgencyEntry;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\AgencyPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 52.4: "Open the demo agency" in one click, on the demo only, and "Find a Soldly agency" from 10 agencies. */
class DemoAgencyEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $jess;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->seed(AgencyPlanSeeder::class);
        $agency = Agency::factory()->create(['email' => DemoAccounts::AGENCY_EMAIL]);
        $this->jess = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['email' => DemoAccounts::TEAM[0][1]]);
    }

    public function test_the_demo_agency_opens_in_one_click_only_on_the_demo(): void
    {
        $this->get('http://localhost/demo-agency')->assertNotFound();
        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $page) => $page->where('demoUrl', null));

        config(['soldly.demo.enabled' => true]);
        $this->get('http://localhost/')->assertInertia(fn (AssertableInertia $page) => $page->where('demoUrl', '/demo-agency'));
        $this->get('http://localhost/demo-agency')->assertRedirect('/agency')->assertSessionHas(DemoAgencyEntry::SESSION, true);
        $this->assertAuthenticatedAs($this->jess);
    }

    public function test_it_never_signs_in_anyone_but_the_demo_agencys_principal(): void
    {
        config(['soldly.demo.enabled' => true]);
        // Jess's email on someone who isn't the demo agency's principal: no entry.
        $this->jess->agencies()->detach();
        $this->get('http://localhost/demo-agency')->assertNotFound();
        $this->assertGuest();
    }

    public function test_someone_signed_in_keeps_their_own_session(): void
    {
        config(['soldly.demo.enabled' => true]);
        $other = User::factory()->create();
        $this->actingAs($other)->get('http://localhost/demo-agency')->assertRedirect('/agency');
        $this->assertAuthenticatedAs($other);
    }

    public function test_demo_visitors_cant_change_the_shared_sign_in(): void
    {
        config(['soldly.demo.enabled' => true]);
        $this->get('http://localhost/demo-agency');
        $before = $this->jess->fresh()?->password;

        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertSessionHas('status', 'The demo agency’s sign-in can’t be changed. Start a free trial to set up your own.');
        $this->patch('/settings/profile', ['name' => 'Someone else', 'email' => 'x@example.com']);
        $this->assertSame($before, $this->jess->fresh()?->password);
        $this->assertSame(DemoAccounts::TEAM[0][1], $this->jess->fresh()?->email);
        $this->get('/settings/password')->assertOk(); // looking is fine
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
