<?php

namespace App\Domain\Identity\SignIn;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Single-use sign-in tokens: emailed sign-in links (15 minutes) and the hand-over from the
 * Google callback on the platform domain to the storefront the person started on (2 minutes).
 * Only a hash is stored; a token works once.
 *
 * Emailed links also carry a six-digit code (Sprint 9.1), for when the email is opened on another
 * device: the code works with the same email address, once, for the same 15 minutes, and five
 * wrong tries end it.
 */
class LoginTokens
{
    public const EMAIL_LINK = 'email_link';

    public const HANDOFF = 'handoff';

    public const MAX_CODE_TRIES = 5;

    public function issue(User $user, string $purpose, ?string $redirectTo = null, ?string $code = null): string
    {
        $token = Str::random(64);

        LoginToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'purpose' => $purpose,
            'redirect_to' => $redirectTo,
            'expires_at' => now()->addMinutes($purpose === self::EMAIL_LINK ? 15 : 2),
            'code_hash' => $code !== null ? self::codeHash($user->id, $code) : null,
        ]);

        return $token;
    }

    /** A fresh six-digit code for an emailed sign-in. */
    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Signs in with the code from the newest emailed link for this email address. Returns the
     * token's record and marks it used, or null when the code is wrong, used, expired or tried
     * too often.
     */
    public function consumeCode(string $email, string $code): ?LoginToken
    {
        $code = trim($code);
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();
        if ($user === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($user, $code): ?LoginToken {
            $record = LoginToken::query()
                ->where('user_id', $user->id)
                ->where('purpose', self::EMAIL_LINK)
                ->whereNotNull('code_hash')
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($record === null || $record->attempts >= self::MAX_CODE_TRIES) {
                return null;
            }

            if (! hash_equals((string) $record->code_hash, self::codeHash($user->id, $code))) {
                $record->forceFill(['attempts' => $record->attempts + 1])->save();

                return null;
            }

            $record->forceFill(['used_at' => now()])->save();

            return $record;
        });
    }

    private static function codeHash(int $userId, string $code): string
    {
        return hash_hmac('sha256', $userId.':'.$code, (string) config('app.key'));
    }

    /** Returns the token's record and marks it used, or null if it is unknown, used or expired. */
    public function consume(string $token): ?LoginToken
    {
        if (strlen($token) !== 64) {
            return null;
        }

        return DB::transaction(function () use ($token): ?LoginToken {
            $record = LoginToken::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            if ($record === null || $record->used_at !== null || $record->expires_at->isPast()) {
                return null;
            }

            $record->forceFill(['used_at' => now()])->save();

            return $record;
        });
    }
}
