<?php

namespace App\Domain\Identity\EmailCodes;

use App\Domain\Demo\Demo;
use App\Domain\Identity\Notifications\EmailCodeNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * A six-digit code emailed to confirm an address (Sprint 53.2, owner test 1c): at sign-up before the account is
 * made, and on "confirm your email" for accounts that exist. Codes last 15 minutes and allow five tries; only a
 * hash is kept. On the test site (demo mode) 123456 also works, so testers are never held up.
 */
class EmailCode
{
    public const MINUTES = 15;

    public const TRIES = 5;

    /** The code that always works on the test site. */
    public const TEST_CODE = '123456';

    /** Emails a new code to the address, replacing any earlier one. */
    public function send(string $email, string $purpose, ?string $name = null): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($email, $purpose), ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(self::MINUTES));
        Notification::route('mail', $email)->notify(new EmailCodeNotification($code, self::MINUTES, $purpose, $name));
    }

    /** True when the code is right; a right code is used up. */
    public function check(string $email, string $code, string $purpose): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if ($this->testCodeWorks() && $code === self::TEST_CODE) {
            return true;
        }
        $key = $this->key($email, $purpose);
        $saved = Cache::get($key);
        if (! is_array($saved) || ($saved['tries'] ?? 0) >= self::TRIES || ! is_string($saved['hash'] ?? null)) {
            return false;
        }
        if (Hash::check($code, $saved['hash'])) {
            Cache::forget($key);

            return true;
        }
        Cache::put($key, ['hash' => $saved['hash'], 'tries' => (int) $saved['tries'] + 1], now()->addMinutes(self::MINUTES));

        return false;
    }

    /** Whether the test code is accepted here, for the hint on the page. */
    public function testCodeWorks(): bool
    {
        return Demo::enabled() || (bool) config('soldly.demo.test_email_code');
    }

    private function key(string $email, string $purpose): string
    {
        return 'email-code:'.$purpose.':'.sha1(mb_strtolower(trim($email)));
    }
}
