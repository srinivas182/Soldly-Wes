<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\PlatformRole;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sprint 19.1 (owner's request): on the test site, staff sign in with email, password and a fixed
 * code instead of an authenticator app. Never on the live site.
 */
class TestTwoFactorCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->admin = User::factory()->create(['email' => 'admin@soldsolo.com.au']);
        $this->admin->forceFill(['platform_role' => PlatformRole::SuperAdmin])->save();
    }

    private function onTheTestSite(): void
    {
        config(['soldly.demo.enabled' => true, 'soldly.demo.test_two_factor_code' => '123456']);
    }

    public function test_staff_sign_in_with_email_password_and_the_test_code(): void
    {
        $this->onTheTestSite();

        $this->post('/login', ['email' => 'admin@soldsolo.com.au', 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/two-factor-challenge')->where('testSite', true));

        $this->post('/two-factor-challenge', ['code' => '123456'])->assertRedirect();
        $this->assertAuthenticatedAs($this->admin);

        // No authenticator set-up is forced on the test site.
        $this->get('/admin')->assertOk();
    }

    public function test_a_wrong_code_is_refused(): void
    {
        $this->onTheTestSite();

        $this->post('/login', ['email' => 'admin@soldsolo.com.au', 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => '654321'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_people_without_two_step_login_are_not_asked_for_a_code(): void
    {
        $this->onTheTestSite();
        $seller = User::factory()->create(['email' => 'kate@seller.test']);

        $this->post('/login', ['email' => 'kate@seller.test', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($seller);
    }

    public function test_real_authenticator_codes_still_work_on_the_test_site(): void
    {
        $this->onTheTestSite();
        $user = User::factory()->withTwoFactor()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => UserFactory::currentTwoFactorCode()])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_code_does_nothing_on_the_live_site(): void
    {
        config(['soldly.demo.enabled' => false, 'soldly.demo.test_two_factor_code' => '123456']);

        // Staff without an authenticator sign in with their password, then must set one up.
        $this->post('/login', ['email' => 'admin@soldsolo.com.au', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/admin')->assertRedirect(route('two-factor.edit'));

        // And the fixed code never passes a real two-step login.
        auth()->logout();
        $user = User::factory()->withTwoFactor()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_code_that_is_not_six_digits_is_ignored(): void
    {
        config(['soldly.demo.enabled' => true, 'soldly.demo.test_two_factor_code' => '1234']);

        $this->post('/login', ['email' => 'admin@soldsolo.com.au', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/admin')->assertRedirect(route('two-factor.edit'));
    }
}
