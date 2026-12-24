<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\Devices\UserAgent;
use App\Domain\Identity\Devices\UserDevice;
use App\Domain\Identity\Notifications\NewDeviceSignIn;
use App\Domain\Identity\TwoFactor\Totp;
use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Security\Notifications\SecurityAlertNotification;
use App\Domain\Shared\Security\SecurityAlerts;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Sprint 62.2: devices, new-device emails, "This wasn't me", sign out everywhere, trusted devices, HQ alerts. */
class SignInSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    private const SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function signIn(User $user, string $agent, ?string $deviceCookie = null): TestResponse
    {
        $request = $this->withHeader('User-Agent', $agent);
        if ($deviceCookie !== null) {
            $request = $request->withCookie(Devices::COOKIE, $deviceCookie);
        }

        return $request->post('/login', ['email' => $user->email, 'password' => 'password']);
    }

    private function signOutOfBrowser(): void
    {
        $this->post('/logout');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    public function test_the_first_sign_in_adds_a_device_and_a_new_device_sends_an_email_with_a_secure_link(): void
    {
        $user = User::factory()->create(['email' => 'jess@example.com']);

        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40))->assertRedirect();
        $this->assertSame('Chrome on Mac', UserDevice::query()->sole()->label());
        Notification::assertNothingSent(); // the very first device is not "new"

        $this->signOutOfBrowser();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40));
        Notification::assertNothingSent(); // same device again

        $this->signOutOfBrowser();
        $this->signIn($user, self::SAFARI_IPHONE, str_repeat('b', 40));
        $this->assertSame(2, UserDevice::query()->count());
        Notification::assertSentTo($user, NewDeviceSignIn::class, function (NewDeviceSignIn $n) use ($user) {
            $mail = $n->toMail($user);

            return $n->device->label() === 'Safari on iPhone'
                && str_contains($n->secureUrl, '/account/secure/')
                && str_contains($n->secureUrl, 'signature=')
                && collect($mail->introLines)->contains(fn ($l) => str_contains((string) $l, 'Safari on iPhone'));
        });
        $this->assertTrue(AuditLog::query()->where('event', 'auth.new_device')->exists());
    }

    public function test_demo_accounts_on_the_test_domain_are_never_emailed(): void
    {
        $user = User::factory()->create(['email' => 'sam@northbank.soldly.test']);
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40));
        $this->signOutOfBrowser();
        $this->signIn($user, self::SAFARI_IPHONE, str_repeat('b', 40));

        $this->assertSame(2, UserDevice::query()->count());
        Notification::assertNothingSent();
    }

    public function test_the_secure_link_opens_a_confirm_page_then_signs_out_everywhere_and_sends_a_reset_link(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $device = UserDevice::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'x'), 'browser' => 'Firefox', 'platform' => 'Windows', 'ip_address' => '203.0.113.9', 'trusted_until' => now()->addDays(5)]);
        $url = app(Devices::class)->secureLink($device);

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('auth/secure-account')
            ->where('device', 'Firefox on Windows')->where('ip', '203.0.113.9')->where('done', false));
        $this->assertNull($user->fresh()?->signed_out_everywhere_at); // opening the link changes nothing

        $this->post($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('done', true));

        $user->refresh();
        $this->assertNotNull($user->signed_out_everywhere_at);
        $this->assertNotNull($device->fresh()?->revoked_at);
        $this->assertNull($device->fresh()?->trusted_until);
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertSentTo($admin, SecurityAlertNotification::class, fn (SecurityAlertNotification $n) => $n->kind === 'account_secured');
        $this->assertTrue(AuditLog::query()->where('event', 'security.alert.account_secured')->exists());

        // An unsigned or altered link is refused.
        $this->get('/account/secure/'.$device->id)->assertForbidden();
        $this->post(str_replace('signature=', 'signature=x', $url))->assertForbidden();
    }

    public function test_signing_out_one_device_or_everywhere_else_ends_those_sessions_on_their_next_request(): void
    {
        $user = User::factory()->create();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40));
        $laptop = UserDevice::query()->sole();
        $phone = UserDevice::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', str_repeat('b', 40)), 'browser' => 'Safari', 'platform' => 'iPhone', 'last_used_at' => now()->subHour()]);

        $this->get('/settings/security')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('settings/security')
            ->has('devices', 2)->where('devices.0.current', true)->where('devices.0.label', 'Chrome on Mac'));

        // Signing out this device from here is refused (use Sign out in the menu).
        $this->post("/settings/security/devices/{$laptop->id}/sign-out")->assertStatus(422);
        $this->post("/settings/security/devices/{$phone->id}/sign-out")->assertRedirect();
        $this->assertNotNull($phone->fresh()?->revoked_at);
        $this->get('/settings/security')->assertOk(); // this device carries on

        // Someone else's device can't be touched.
        $other = UserDevice::query()->create(['user_id' => User::factory()->create()->id, 'token_hash' => hash('sha256', 'z')]);
        $this->post("/settings/security/devices/{$other->id}/sign-out")->assertNotFound();

        // Sign out everywhere else needs the password.
        $this->post('/settings/security/sign-out-others', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/settings/security/sign-out-others', ['password' => 'password'])->assertSessionHas('status');
        $this->get('/settings/security')->assertOk(); // still signed in here
    }

    public function test_a_session_signed_out_from_elsewhere_is_ended(): void
    {
        $user = User::factory()->create();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40));
        $this->get('/settings/security')->assertOk();

        // Another device chooses "Sign out everywhere else".
        $this->travel(5)->seconds();
        $user->forceFill(['signed_out_everywhere_at' => now()])->save();
        $this->app['auth']->forgetGuards(); // the next request loads the account afresh, as in production

        $this->get('/settings/security')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_revoked_device_is_signed_out_on_its_next_request(): void
    {
        $user = User::factory()->create();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40));
        $this->travel(5)->seconds();
        UserDevice::query()->sole()->forceFill(['revoked_at' => now()])->save();

        $this->get('/settings/security')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_changing_the_password_signs_out_every_other_device(): void
    {
        $user = User::factory()->create();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40));
        $phone = UserDevice::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'p')]);

        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'N3w-long-password!', 'password_confirmation' => 'N3w-long-password!'])
            ->assertSessionHas('status', 'Password changed. Your other devices were signed out.');
        $this->assertNotNull($phone->fresh()?->revoked_at);
        $this->assertNull(UserDevice::query()->where('token_hash', hash('sha256', str_repeat('a', 40)))->value('revoked_at'));
        $this->get('/settings/security')->assertOk();
    }

    public function test_a_trusted_device_skips_the_two_step_code_for_30_days_but_never_for_hq_staff(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40))->assertRedirect(route('two-factor.login'));
        $this->get(route('two-factor.login'))->assertInertia(fn (AssertableInertia $p) => $p->where('canTrust', true)->where('trustDays', 30));

        $totp = app(Totp::class);
        $this->post(route('two-factor.login.store'), ['code' => $totp->codeAt('JBSWY3DPEHPK3PXP', time()), 'trust_device' => true])->assertRedirect();
        $device = UserDevice::query()->sole();
        $this->assertTrue($device->isTrusted());

        $this->signOutOfBrowser();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40))->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // Another browser still asks.
        $this->signOutOfBrowser();
        $this->signIn($user, self::SAFARI_IPHONE, str_repeat('b', 40))->assertRedirect(route('two-factor.login'));

        // After 30 days it asks again.
        $this->flushSession();
        $this->travel(31)->days();
        $this->signIn($user, self::CHROME_MAC, str_repeat('a', 40))->assertRedirect(route('two-factor.login'));

        // HQ staff are never offered it, and an old trust doesn't count for them.
        $this->flushSession();
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        UserDevice::query()->create(['user_id' => $admin->id, 'token_hash' => hash('sha256', str_repeat('c', 40)), 'trusted_until' => now()->addDays(10)]);
        $this->signIn($admin, self::CHROME_MAC, str_repeat('c', 40))->assertRedirect(route('two-factor.login'));
        $this->get(route('two-factor.login'))->assertInertia(fn (AssertableInertia $p) => $p->where('canTrust', false));
    }

    public function test_turning_two_step_login_off_clears_trust(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $device = UserDevice::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'a'), 'trusted_until' => now()->addDays(10)]);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete('/settings/two-factor')->assertRedirect();
        $this->assertNull($device->fresh()?->trusted_until);
    }

    public function test_hq_is_alerted_about_repeated_failed_sign_ins_once_an_hour(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $alerts = app(SecurityAlerts::class);

        for ($i = 0; $i < SecurityAlerts::FAILED_PER_ACCOUNT - 1; $i++) {
            $alerts->failedSignIn('jess@example.com', '198.51.100.'.$i);
        }
        Notification::assertNothingSent();

        $alerts->failedSignIn('jess@example.com', '198.51.100.99');
        Notification::assertSentTo($admin, SecurityAlertNotification::class, fn (SecurityAlertNotification $n) => $n->kind === 'failed_logins' && str_contains($n->summary, 'jess@example.com'));

        // The same alert again within the hour: logged, not emailed again.
        $alerts->raise('failed_logins', 'again', 'failed:email:jess@example.com');
        Notification::assertSentToTimes($admin, SecurityAlertNotification::class, 1);
        $this->assertSame(2, AuditLog::query()->where('event', 'security.alert.failed_logins')->count());
    }

    public function test_failed_sign_ins_through_the_form_are_counted(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create(['email' => 'target@example.com']);

        for ($i = 0; $i < SecurityAlerts::FAILED_PER_ACCOUNT; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$i])->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        Notification::assertSentTo($admin, SecurityAlertNotification::class, fn (SecurityAlertNotification $n) => $n->kind === 'failed_logins');
    }

    public function test_hq_staff_signing_in_on_a_new_device_alerts_the_super_admins(): void
    {
        $admin = User::factory()->superAdmin()->create(['email' => 'boss@example.com']);
        $staff = User::factory()->superAdmin()->create(['email' => 'staff@example.com']);
        UserDevice::query()->create(['user_id' => $staff->id, 'token_hash' => hash('sha256', 'old')]);

        app(Devices::class)->signedIn($staff, request()->duplicate(server: ['HTTP_USER_AGENT' => self::CHROME_MAC, 'REMOTE_ADDR' => '203.0.113.5']));

        Notification::assertSentTo($admin, SecurityAlertNotification::class, fn (SecurityAlertNotification $n) => $n->kind === 'staff_new_device');
    }

    public function test_the_hq_security_page_is_for_super_admins(): void
    {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();
        app(SecurityAlerts::class)->raise('lockout', 'Sign-in to a@example.com was locked.', 'lockout:a');

        $this->actingAs($admin)->get('http://localhost/admin/security')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('admin/security')->where('show', 'alerts')->has('rows', 1)->where('counts24h.alerts', 1));

        $support = User::factory()->withTwoFactor()->create(['platform_role' => 'support']);
        $this->actingAs($support)->get('http://localhost/admin/security')->assertForbidden();
    }

    public function test_browsers_and_systems_are_named_plainly(): void
    {
        $this->assertSame(['browser' => 'Chrome', 'platform' => 'Mac'], UserAgent::describe(self::CHROME_MAC));
        $this->assertSame(['browser' => 'Safari', 'platform' => 'iPhone'], UserAgent::describe(self::SAFARI_IPHONE));
        $this->assertSame('Edge', UserAgent::describe('Mozilla/5.0 (Windows NT 10.0) Chrome/131 Safari/537.36 Edg/131.0')['browser']);
        $this->assertSame(['browser' => null, 'platform' => null], UserAgent::describe(null));
    }
}
