<?php

namespace App\Domain\Billing\Stripe;

/**
 * Checks the Stripe-Signature header: HMAC-SHA256 of "timestamp.payload" with the endpoint's
 * signing secret, within five minutes. Several secrets are accepted (platform and Connect
 * endpoints, and during secret rotation).
 */
class WebhookSignature
{
    public const TOLERANCE = 300;

    /**
     * @param  list<string>  $secrets
     */
    public function valid(string $payload, ?string $header, array $secrets, ?int $now = null): bool
    {
        if ($header === null || $header === '' || $secrets === []) {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === [] || abs(($now ?? time()) - $timestamp) > self::TOLERANCE) {
            return false;
        }

        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Builds a header, for tests and local tools. */
    public static function sign(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }
}
