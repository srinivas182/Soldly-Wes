<?php

namespace App\Domain\Identity\SignIn;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Single-use sign-in tokens: emailed sign-in links (15 minutes) and the hand-over from the
 * Google callback on the platform domain to the storefront the person started on (2 minutes).
 * Only a hash is stored; a token works once.
 */
class LoginTokens
{
    public const EMAIL_LINK = 'email_link';

    public const HANDOFF = 'handoff';

    public function issue(User $user, string $purpose, ?string $redirectTo = null): string
    {
        $token = Str::random(64);

        LoginToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'purpose' => $purpose,
            'redirect_to' => $redirectTo,
            'expires_at' => now()->addMinutes($purpose === self::EMAIL_LINK ? 15 : 2),
        ]);

        return $token;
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
