<?php

namespace Tests\Feature\Demo;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 48.8: a demo sign-in for every agency role, added without resetting the demo. */
class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_demo_accounts_are_added_and_nothing_else_changes(): void
    {
        config(['soldly.demo.enabled' => true]);
        $agency = Agency::factory()->create(['email' => 'hello@northbank.soldly.test']);
        $jess = User::factory()->memberOf($agency, AgencyRole::Principal)->create(['email' => 'jess@northbank.soldly.test', 'name' => 'Jess Morgan']);
        $hash = $jess->password;

        $this->artisan('soldly:demo:accounts')->expectsOutputToContain('olivia@northbank.soldly.test')->assertSuccessful();

        $olivia = User::query()->where('email', 'olivia@northbank.soldly.test')->firstOrFail();
        $this->assertSame(AgencyRole::Admin, $olivia->memberships()->firstOrFail()->role);
        $this->assertTrue(password_verify('password', (string) $olivia->password));
        $this->assertSame($hash, $jess->fresh()?->password, 'Existing accounts are left as they are.');
        $this->assertSame(5, $agency->memberships()->count());

        $this->artisan('soldly:demo:accounts')->assertSuccessful(); // safe to run again
        $this->assertSame(5, $agency->memberships()->count());
    }

    public function test_it_does_nothing_on_the_live_site(): void
    {
        config(['soldly.demo.enabled' => false]);
        Agency::factory()->create(['email' => 'hello@northbank.soldly.test']);
        $this->artisan('soldly:demo:accounts')->assertFailed();
        $this->assertFalse(User::query()->where('email', 'olivia@northbank.soldly.test')->exists());
    }

    public function test_the_agency_admin_has_a_one_click_demo_sign_in(): void
    {
        config(['soldly.demo.enabled' => true]);
        $agency = Agency::factory()->create(['email' => 'hello@northbank.soldly.test']);
        $this->artisan('soldly:demo:accounts')->assertSuccessful();
        $this->post('/demo/sign-in', ['role' => 'agency_admin'])->assertRedirect('/agency');
        $this->assertAuthenticatedAs(User::query()->where('email', 'olivia@northbank.soldly.test')->firstOrFail());
    }
}
