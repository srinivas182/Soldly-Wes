<?php

namespace App\Domain\Sale;

use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * A six-digit code emailed to a conveyancer before their workspace opens, so a forwarded link alone
 * isn't enough. Codes last 15 minutes; five wrong tries end the code.
 */
class EmailCode
{
    public function send(string $email, string $purpose): void
    {
        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($email, $purpose), ['hash' => hash('sha256', $code.$email), 'tries' => 0], now()->addMinutes(15));
        Mail::raw('Your '.Brand::name()." code is {$code}. It lasts 15 minutes.", fn ($m) => $m->to($email)->subject('Your '.Brand::name().' code'));
    }

    public function check(string $email, string $purpose, string $code): bool
    {
        $key = $this->key($email, $purpose);
        /** @var array{hash: string, tries: int}|null $saved */
        $saved = Cache::get($key);
        if ($saved === null || $saved['tries'] >= 5) {
            return false;
        }
        if (! hash_equals($saved['hash'], hash('sha256', trim($code).$email))) {
            Cache::put($key, ['hash' => $saved['hash'], 'tries' => $saved['tries'] + 1], now()->addMinutes(15));

            return false;
        }
        Cache::forget($key);

        return true;
    }

    private function key(string $email, string $purpose): string
    {
        return 'email-code:'.$purpose.':'.sha1(strtolower($email));
    }
}
