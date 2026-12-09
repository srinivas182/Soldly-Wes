<?php

namespace App\Domain\Verification;

use RuntimeException;

/** Turns a public JSON Web Key (RSA or P-256) into a PEM that OpenSSL understands. */
class Jwk
{
    /**
     * @param  array<string, mixed>  $jwk
     */
    public static function toPem(array $jwk): string
    {
        $der = match ($jwk['kty'] ?? null) {
            'RSA' => self::rsa(Jws::unb64((string) ($jwk['n'] ?? '')), Jws::unb64((string) ($jwk['e'] ?? ''))),
            'EC' => self::ec(Jws::unb64((string) ($jwk['x'] ?? '')), Jws::unb64((string) ($jwk['y'] ?? ''))),
            default => throw new RuntimeException('Unsupported key type.'),
        };

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /**
     * The public half of a private key, as a JWK (for publishing our own keys).
     *
     * @return array<string, string>
     */
    public static function fromPrivatePem(string $pem, string $kid, string $alg = 'PS256'): array
    {
        $key = openssl_pkey_get_private($pem);
        $details = $key !== false ? openssl_pkey_get_details($key) : false;
        if ($details === false) {
            throw new RuntimeException('The key could not be read.');
        }
        if ($details['type'] === OPENSSL_KEYTYPE_RSA) {
            return ['kty' => 'RSA', 'kid' => $kid, 'use' => 'sig', 'alg' => $alg, 'n' => Jws::b64($details['rsa']['n']), 'e' => Jws::b64($details['rsa']['e'])];
        }

        return ['kty' => 'EC', 'kid' => $kid, 'use' => 'sig', 'alg' => 'ES256', 'crv' => 'P-256', 'x' => Jws::b64($details['ec']['x']), 'y' => Jws::b64($details['ec']['y'])];
    }

    private static function rsa(string $n, string $e): string
    {
        $seq = self::seq(self::int($n).self::int($e));
        $algorithm = self::seq("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00"); // rsaEncryption, NULL

        return self::seq($algorithm.self::bitString($seq));
    }

    private static function ec(string $x, string $y): string
    {
        $algorithm = self::seq("\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07"); // id-ecPublicKey, P-256

        return self::seq($algorithm.self::bitString("\x04".str_pad($x, 32, "\0", STR_PAD_LEFT).str_pad($y, 32, "\0", STR_PAD_LEFT)));
    }

    private static function int(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");
        if ($bytes === '' || ord($bytes[0]) & 0x80) {
            $bytes = "\0".$bytes;
        }

        return "\x02".self::len(strlen($bytes)).$bytes;
    }

    private static function seq(string $body): string
    {
        return "\x30".self::len(strlen($body)).$body;
    }

    private static function bitString(string $body): string
    {
        return "\x03".self::len(strlen($body) + 1)."\0".$body;
    }

    private static function len(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = ltrim(pack('N', $length), "\0");

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
