<?php

namespace App\Domain\Identity\TwoFactor;

use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Setting up, confirming, checking and turning off two-step login for a user.
 */
class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(
        private readonly Totp $totp,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Start set-up: a new secret and recovery codes, not yet confirmed.
     */
    public function enable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => $this->totp->generateSecret(),
            'two_factor_recovery_codes' => $this->newRecoveryCodes(),
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();

        $this->audit->log('two_factor.setup_started', $user);
    }

    /**
     * Finish set-up with a code from the authenticator app.
     */
    public function confirm(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;

        if ($secret === null || $user->two_factor_confirmed_at !== null) {
            return false;
        }

        $step = $this->totp->verify($secret, $code);

        if ($step === null) {
            return false;
        }

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_step' => $step,
        ])->save();

        $this->audit->log('two_factor.enabled', $user);

        return true;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();

        $this->audit->log('two_factor.disabled', $user);
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        $this->audit->log('two_factor.recovery_codes_regenerated', $user);

        return $codes;
    }

    /**
     * Check an authenticator code at sign-in. Each code works only once.
     */
    public function verifyCode(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;

        if ($secret === null || ! $user->hasTwoFactorEnabled()) {
            return false;
        }

        $step = $this->totp->verify($secret, $code, afterStep: $user->two_factor_last_used_step);

        if ($step === null) {
            return false;
        }

        $user->forceFill(['two_factor_last_used_step' => $step])->save();

        return true;
    }

    /**
     * Check a recovery code at sign-in and use it up.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = strtoupper(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = array_search($code, $codes, true);

        if (! $user->hasTwoFactorEnabled() || $index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
        $this->audit->log('two_factor.recovery_code_used', $user, [], ['remaining' => count($codes)]);

        return true;
    }

    public function qrCodeUri(User $user): ?string
    {
        if ($user->two_factor_secret === null) {
            return null;
        }

        return $this->totp->provisioningUri($user->two_factor_secret, $user->email, (string) config('app.name'));
    }

    /**
     * @return list<string>
     */
    private function newRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = strtoupper(Str::random(5).'-'.Str::random(5));
        }

        return $codes;
    }
}
