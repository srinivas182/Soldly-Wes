<?php

namespace App\Domain\Inspection;

use App\Domain\Contact\Phone;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Domain\Messaging\TwilioClient;
use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * A six-digit code to the buyer's mobile before they can ask a private seller for a private
 * inspection, so sellers know who is coming. Falls back to the buyer's email while SMS is not
 * set up. Codes last 10 minutes; five wrong tries end the code.
 */
class MobileVerification
{
    public function __construct(private readonly TwilioClient $twilio) {}

    public function send(string $phone, ?string $email): string
    {
        $mobile = Phone::normalise($phone);
        if (! Phone::isMobile($mobile)) {
            throw ValidationException::withMessages(['phone' => 'Enter an Australian mobile number.']);
        }
        $code = (string) random_int(100000, 999999);
        Cache::put($this->key((string) $mobile), ['hash' => hash('sha256', $code.$mobile), 'tries' => 0], now()->addMinutes(10));
        $text = 'Your '.Brand::name()." code is {$code}. It lasts 10 minutes.";

        if ($this->twilio->configured() && (string) config('messaging.twilio.sms_from') !== '') {
            $this->twilio->send(['To' => (string) $mobile, 'From' => (string) config('messaging.twilio.sms_from'), 'Body' => $text]);

            return 'sms';
        }
        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Enter your email so we can send you a code.']);
        }
        Mail::raw($text, fn ($m) => $m->to($email)->subject('Your '.Brand::name().' code'));

        return 'email';
    }

    public function check(string $phone, string $code): bool
    {
        $mobile = (string) Phone::normalise($phone);
        $key = $this->key($mobile);
        /** @var array{hash: string, tries: int}|null $saved */
        $saved = Cache::get($key);
        // On the demo site the test code works here too, like at sign-in (Sprint 70.10), and also when it is typed
        // before "Text me a code" was pressed: the page shows it up front (retest 31 Dec 2026, Sprint 70.12).
        if (TestTwoFactorCode::matches($code) && ($saved === null || $saved['tries'] < 5)) {
            Cache::forget($key);

            return true;
        }
        if ($saved === null || $saved['tries'] >= 5) {
            return false;
        }
        if (! hash_equals($saved['hash'], hash('sha256', trim($code).$mobile))) {
            Cache::put($key, ['hash' => $saved['hash'], 'tries' => $saved['tries'] + 1], now()->addMinutes(10));

            return false;
        }
        Cache::forget($key);

        return true;
    }

    private function key(string $mobile): string
    {
        return 'inspection-code:'.sha1($mobile);
    }
}
