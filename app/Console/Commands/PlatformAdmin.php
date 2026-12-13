<?php

namespace App\Console\Commands;

use App\Domain\Identity\Enums\PlatformRole;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Sets up SoldSolo staff sign-in from the server (Sprint 19.1). Prints a one-time link to choose a
 * password, so no password is ever shown in logs. Two-step login is set up on first sign-in.
 *
 *   php artisan soldly:admin admin@soldsolo.com.au            super admin + set-password link
 *   php artisan soldly:admin help@soldsolo.com.au --support   support staff (read-only)
 *   php artisan soldly:admin someone@x.com --reset-two-factor lost phone: set up two-step again
 *   php artisan soldly:admin old@x.com --revoke               no longer staff
 */
class PlatformAdmin extends Command
{
    protected $signature = 'soldly:admin {email} {--name=SoldSolo Admin : Name for a new account}
        {--support : Support staff (read-only) instead of super admin}
        {--reset-two-factor : Clear two-step login so it is set up again at the next sign-in}
        {--revoke : Remove staff access and sign-in from this account}';

    protected $description = 'Create or update a SoldSolo staff account and print a one-time set-password link';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }
        $user = User::query()->where('email', $email)->first();

        if ($this->option('revoke')) {
            if ($user === null || ! $user->isPlatformStaff()) {
                $this->warn("{$email} is not ".Brand::name().' staff. Nothing changed.');

                return self::SUCCESS;
            }
            $user->forceFill(['platform_role' => null, 'password' => Hash::make(Str::password(64)), 'remember_token' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
            $this->info("{$email} is no longer ".Brand::name().' staff, and its password no longer works.');

            return self::SUCCESS;
        }

        $role = $this->option('support') ? PlatformRole::Support : PlatformRole::SuperAdmin;
        if ($user === null) {
            $user = User::query()->create(['name' => (string) $this->option('name'), 'email' => $email, 'password' => Hash::make(Str::password(64))]);
        }
        $user->forceFill(['platform_role' => $role, 'email_verified_at' => $user->email_verified_at ?? now()]);
        if ($this->option('reset-two-factor')) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
        }
        $user->save();

        $token = Password::createToken($user);
        $link = route('password.reset', ['token' => $token, 'email' => $email]);
        $minutes = (int) config('auth.passwords.users.expire', 60);

        $this->info("{$email} is a ".Brand::name()." {$role->label()}.");
        $this->line('');
        $this->line("Open this link within {$minutes} minutes to choose a password (it works once):");
        $this->line($link);
        $this->line('');
        $this->line('After choosing a password, sign in. '.Brand::name().' then asks you to set up two-step login with an authenticator app.');

        return self::SUCCESS;
    }
}
