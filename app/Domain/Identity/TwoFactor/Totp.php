<?php

namespace App\Domain\Identity\TwoFactor;

/**
 * Time-based one-time passwords (RFC 6238) for authenticator apps.
 *
 * 30-second steps, SHA-1, 6 digits: the settings every common authenticator app supports.
 */
class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new random secret, base32 encoded (160 bits). */
    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    /** The time step for a Unix timestamp. */
    public function stepAt(int $timestamp): int
    {
        return intdiv($timestamp, self::PERIOD);
    }

    /** The code for a given time step. */
    public function codeForStep(string $secret, int $step, int $digits = self::DIGITS): string
    {
        $key = $this->base32Decode($secret);
        $counter = pack('N*', 0, $step);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public function codeAt(string $secret, int $timestamp): string
    {
        return $this->codeForStep($secret, $this->stepAt($timestamp));
    }

    /**
     * The matching time step if the code is valid within ±$window steps, otherwise null.
     * Codes at or before $afterStep are refused so a code cannot be used twice.
     */
    public function verify(string $secret, string $code, ?int $timestamp = null, int $window = 1, ?int $afterStep = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $current = $this->stepAt($timestamp ?? time());

        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $current + $offset;

            if ($afterStep !== null && $step <= $afterStep) {
                continue;
            }

            if (hash_equals($this->codeForStep($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** The otpauth:// URI an authenticator app reads from a QR code. */
    public function provisioningUri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer).':'.rawurlencode($account);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::BASE32_ALPHABET[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $encoded;
    }

    public function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(rtrim(preg_replace('/\s+/', '', $encoded) ?? '', '='));
        $bits = '';

        foreach (str_split($encoded) as $char) {
            $position = strpos(self::BASE32_ALPHABET, $char);

            if ($position === false) {
                throw new \InvalidArgumentException('The secret is not valid base32.');
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr((int) bindec($chunk));
            }
        }

        return $bytes;
    }
}
