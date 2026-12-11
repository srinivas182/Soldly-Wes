<?php

namespace App\Domain\Identity\TwoFactor;

use App\Domain\Demo\Demo;
use App\Models\User;

/**
 * A fixed two-step login code for the test site (Sprint 19.1, owner's request). Only ever works
 * when demo mode is on and SOLDLY_TEST_TWO_FACTOR_CODE is a six-digit code. Then SoldSolo staff
 * sign in with email, password and that code, without setting up an authenticator app. On the
 * live site (demo mode off) it does nothing and real two-step login is required as before.
 */
final class TestTwoFactorCode
{
    public static function code(): ?string
    {
        if (! Demo::enabled()) {
            return null;
        }
        $code = trim((string) config('soldly.demo.test_two_factor_code'));

        return preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }

    public static function active(): bool
    {
        return self::code() !== null;
    }

    /** Whether this person is asked for a code after their password. */
    public static function required(User $user): bool
    {
        return $user->hasTwoFactorEnabled() || (self::active() && $user->isPlatformStaff());
    }

    public static function matches(string $code): bool
    {
        $expected = self::code();

        return $expected !== null && hash_equals($expected, trim($code));
    }
}
