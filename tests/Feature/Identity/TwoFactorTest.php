<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\TwoFactor\Totp;
use App\Domain\Shared\Audit\AuditLog;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_set_up_and_confirm_two_step_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/settings/two-factor')
            ->assertRedirect('/settings/two-factor');

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertCount(8, $user->two_factor_recovery_codes ?? []);

        $code = (new Totp)->codeAt((string) $user->two_factor_secret, time());

        $this->actingAs($user)
            ->post('/settings/two-factor/confirm', ['code' => $code])
            ->assertRedirect('/settings/two-factor')
            ->assertSessionHas('status', 'two-factor-enabled');

        $this->assertTrue($user->refresh()->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()->where('event', 'two_factor.enabled')->exists());
    }

    public function test_secret_is_encrypted_at_rest(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $raw = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');

        $this->assertIsString($raw);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $raw);
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->refresh()->two_factor_secret);
    }

    public function test_wrong_code_does_not_confirm_set_up(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->post('/settings/two-factor');

        $this->actingAs($user)
            ->post('/settings/two-factor/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertFalse($user->refresh()->hasTwoFactorEnabled());
    }

    public function test_turning_on_requires_recent_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/settings/two-factor')->assertRedirect('/confirm-password');
    }

    public function test_sign_in_asks_for_code_when_two_step_login_is_on(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
        $this->assertSame($user->id, session(LoginRequest::SESSION_USER));
    }

    public function test_valid_code_completes_sign_in(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->post('/two-factor-challenge', ['code' => UserFactory::currentTwoFactorCode()])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $code = UserFactory::currentTwoFactorCode();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => $code]);
        $this->post('/logout');

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wrong_code_is_refused_and_audited(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertTrue(AuditLog::query()->where('event', 'auth.two_factor_failed')->where('user_id', $user->id)->exists());
    }

    public function test_recovery_code_signs_in_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => 'aaaaa-bbbbb'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['CCCCC-DDDDD'], $user->refresh()->two_factor_recovery_codes);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => 'AAAAA-BBBBB'])->assertSessionHasErrors('recovery_code');
    }

    public function test_challenge_page_needs_a_pending_sign_in(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');
    }

    public function test_user_can_turn_two_step_login_off(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/settings/two-factor')
            ->assertRedirect('/settings/two-factor');

        $this->assertFalse($user->refresh()->hasTwoFactorEnabled());
        $this->assertNull($user->two_factor_secret);
    }

    public function test_platform_staff_cannot_turn_two_step_login_off(): void
    {
        $user = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/settings/two-factor')
            ->assertForbidden();
    }

    public function test_settings_page_renders(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings/two-factor')->assertOk();
    }
}
