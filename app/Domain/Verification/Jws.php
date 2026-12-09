<?php

namespace App\Domain\Verification;

use RuntimeException;

/**
 * Compact JSON Web Signatures for ConnectID: request objects and client assertions are signed
 * (PS256), and ID tokens from the banks are verified against their published keys (PS256, RS256
 * or ES256).
 */
class Jws
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public static function sign(array $payload, string $privateKeyPem, string $kid, string $alg = 'PS256', string $typ = 'JWT'): string
    {
        $input = self::b64(json_encode(['alg' => $alg, 'kid' => $kid, 'typ' => $typ], JSON_UNESCAPED_SLASHES) ?: '').'.'.self::b64(json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '');
        $signature = match ($alg) {
            'PS256' => Pss::sign($input, $privateKeyPem),
            'ES256' => self::es256Sign($input, $privateKeyPem),
            default => throw new RuntimeException("Unsupported algorithm {$alg}."),
        };

        return $input.'.'.self::b64($signature);
    }

    /**
     * Verifies the signature with the matching key from a JWKS, and returns the claims.
     *
     * @param  array{keys?: list<array<string, mixed>>}  $jwks
     * @return array<string, mixed>
     */
    public static function verify(string $token, array $jwks): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Not a signed token.');
        }
        $header = json_decode(self::unb64($parts[0]), true);
        $claims = json_decode(self::unb64($parts[1]), true);
        if (! is_array($header) || ! is_array($claims)) {
            throw new RuntimeException('The token could not be read.');
        }
        $alg = (string) ($header['alg'] ?? '');
        $kid = $header['kid'] ?? null;
        $key = null;
        foreach ($jwks['keys'] ?? [] as $jwk) {
            if (($kid === null || ($jwk['kid'] ?? null) === $kid) && ($jwk['use'] ?? 'sig') === 'sig') {
                $key = $jwk;
                break;
            }
        }
        if ($key === null) {
            throw new RuntimeException('No key matches the token.');
        }
        $pem = Jwk::toPem($key);
        $input = $parts[0].'.'.$parts[1];
        $signature = self::unb64($parts[2]);
        $ok = match ($alg) {
            'PS256' => Pss::verify($input, $signature, $pem),
            'RS256' => openssl_verify($input, $signature, $pem, OPENSSL_ALGO_SHA256) === 1,
            'ES256' => strlen($signature) === 64 && openssl_verify($input, self::rawToDer($signature), $pem, OPENSSL_ALGO_SHA256) === 1,
            default => false,
        };
        if (! $ok) {
            throw new RuntimeException('The token signature is not valid.');
        }

        return $claims;
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function unb64(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/').str_repeat('=', (4 - strlen($data) % 4) % 4), true);
    }

    private static function es256Sign(string $input, string $pem): string
    {
        if (! openssl_sign($input, $der, $pem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed.');
        }

        return self::derToRaw($der);
    }

    /** ECDSA signatures are DER from OpenSSL but R||S (64 bytes) in JWS. */
    private static function derToRaw(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7F) : 0);
        $rLen = ord($der[$offset + 1]);
        $r = substr($der, $offset + 2, $rLen);
        $sLen = ord($der[$offset + 2 + $rLen + 1]);
        $s = substr($der, $offset + 2 + $rLen + 2, $sLen);

        return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT).str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    }

    private static function rawToDer(string $raw): string
    {
        $int = function (string $x): string {
            $x = ltrim($x, "\0");
            if ($x === '' || ord($x[0]) & 0x80) {
                $x = "\0".$x;
            }

            return "\x02".chr(strlen($x)).$x;
        };
        $body = $int(substr($raw, 0, 32)).$int(substr($raw, 32, 32));

        return "\x30".chr(strlen($body)).$body;
    }
}
