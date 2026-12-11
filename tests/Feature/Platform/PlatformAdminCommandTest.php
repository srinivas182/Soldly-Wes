<?php

namespace Tests\Feature\Platform;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Staff\PlatformStaffSnapshot;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Sprint 19.1: SoldSolo staff sign-in is set up from the server with a one-time link; no password
 * is ever printed, and staff keep their sign-in through the nightly demo rebuild.
 */
class PlatformAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_super_admin_and_prints_a_one_time_set_password_link(): void
    {
        $this->assertSame(0, Artisan::call('soldly:admin', ['email' => 'Admin@SoldSolo.com.au']));
        $output = Artisan::output();

        $admin = User::query()->where('email', 'admin@soldsolo.com.au')->sole();
        $this->assertSame(PlatformRole::SuperAdmin, $admin->platform_role);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertStringContainsString('/reset-password/', $output);
        preg_match('#/reset-password/([^?\s]+)\?email=([^\s]+)#', $output, $m);
        $this->assertNotEmpty($m);

        // The link sets a password, and the old random one never worked.
        $this->post('/reset-password', ['token' => $m[1], 'email' => 'admin@soldsolo.com.au', 'password' => 'A-long-new-Passw0rd!', 'password_confirmation' => 'A-long-new-Passw0rd!'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('A-long-new-Passw0rd!', $admin->refresh()->password));
    }

    public function test_it_promotes_an_existing_account_and_can_make_support_staff(): void
    {
        $user = User::factory()->create(['email' => 'help@soldsolo.com.au']);

        Artisan::call('soldly:admin', ['email' => 'help@soldsolo.com.au', '--support' => true]);

        $this->assertSame(PlatformRole::Support, $user->refresh()->platform_role);
        $this->assertSame(1, User::query()->where('email', 'help@soldsolo.com.au')->count());
    }

    public function test_it_resets_two_step_login_and_revokes_access(): void
    {
        $user = User::factory()->create(['email' => 'old@soldly.test']);
        $user->forceFill(['platform_role' => PlatformRole::SuperAdmin, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        Artisan::call('soldly:admin', ['email' => 'old@soldly.test', '--reset-two-factor' => true]);
        $this->assertFalse($user->refresh()->hasTwoFactorEnabled());
        $this->assertTrue($user->isSuperAdmin());

        $old = $user->password;
        Artisan::call('soldly:admin', ['email' => 'old@soldly.test', '--revoke' => true]);
        $user->refresh();
        $this->assertFalse($user->isPlatformStaff());
        $this->assertNotSame($old, $user->password);
    }

    public function test_it_rejects_a_bad_email(): void
    {
        $this->assertSame(1, Artisan::call('soldly:admin', ['email' => 'not-an-email']));
        $this->assertSame(0, User::query()->count());
    }

    public function test_seeding_never_prints_the_super_admin_password(): void
    {
        config(['soldly.admin.email' => 'admin@soldsolo.com.au', 'soldly.admin.password' => null, 'soldly.demo_data' => false]);

        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('soldly:admin admin@soldsolo.com.au', $output);
        $this->assertStringNotContainsString(' / ', $output);
        $this->assertTrue(User::query()->where('email', 'admin@soldsolo.com.au')->sole()->isSuperAdmin());
    }

    public function test_staff_keep_their_sign_in_through_a_rebuild(): void
    {
        $admin = User::factory()->create(['email' => 'admin@soldsolo.com.au', 'password' => Hash::make('Kept-Passw0rd!')]);
        $admin->forceFill(['platform_role' => PlatformRole::SuperAdmin, 'two_factor_secret' => encrypt('totp-secret'), 'two_factor_confirmed_at' => now()])->save();
        User::factory()->create(['email' => 'kate@seller.soldly.test']);

        $snapshot = app(PlatformStaffSnapshot::class);
        $staff = $snapshot->take();
        $this->assertCount(1, $staff);

        // The rebuild: everything gone, then the seeder makes the admin again with a new password.
        User::query()->delete();
        User::factory()->create(['email' => 'admin@soldsolo.com.au', 'password' => Hash::make('random')]);

        $this->assertSame(1, $snapshot->restore($staff));
        $restored = User::query()->where('email', 'admin@soldsolo.com.au')->sole();
        $this->assertTrue(Hash::check('Kept-Passw0rd!', $restored->password));
        $this->assertTrue($restored->hasTwoFactorEnabled());
        $this->assertSame('totp-secret', decrypt((string) $restored->two_factor_secret));
        $this->assertTrue($restored->isSuperAdmin());
        $this->assertSame(1, User::query()->count());
    }
}
