<?php

namespace App\Domain\Verification;

use RuntimeException;

/**
 * RSASSA-PSS with SHA-256 (the PS256 JWS algorithm), which ConnectID requires. PHP's OpenSSL
 * functions only sign with PKCS#1 v1.5, so the PSS encoding (RFC 8017 section 9.1) is done here
 * and the raw RSA operation is left to OpenSSL.
 */
class Pss
{
    private const HASH_LENGTH = 32;

    public static function sign(string $message, string $privateKeyPem): string
    {
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false) {
            throw new RuntimeException('The signing key could not be read.');
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new RuntimeException('PS256 needs an RSA key.');
        }
        $modBits = (int) $details['bits'];
        $k = intdiv($modBits + 7, 8);
        $em = self::encode(hash('sha256', $message, true), $modBits - 1);
        $em = str_pad($em, $k, "\0", STR_PAD_LEFT);
        if (! openssl_private_encrypt($em, $signature, $key, OPENSSL_NO_PADDING)) {
            throw new RuntimeException('Signing failed.');
        }

        return $signature;
    }

    public static function verify(string $message, string $signature, string $publicKeyPem): bool
    {
        $key = openssl_pkey_get_public($publicKeyPem);
        if ($key === false) {
            return false;
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            return false;
        }
        $modBits = (int) $details['bits'];
        $k = intdiv($modBits + 7, 8);
        if (strlen($signature) !== $k || ! openssl_public_decrypt($signature, $em, $key, OPENSSL_NO_PADDING)) {
            return false;
        }
        $emBits = $modBits - 1;
        $emLen = intdiv($emBits + 7, 8);
        $em = substr(str_pad($em, $k, "\0", STR_PAD_LEFT), $k - $emLen);

        return self::check(hash('sha256', $message, true), $em, $emBits);
    }

    private static function encode(string $mHash, int $emBits): string
    {
        $emLen = intdiv($emBits + 7, 8);
        $salt = random_bytes(self::HASH_LENGTH);
        $h = hash('sha256', str_repeat("\0", 8).$mHash.$salt, true);
        $db = str_repeat("\0", $emLen - 2 * self::HASH_LENGTH - 2)."\x01".$salt;
        $maskedDb = $db ^ self::mgf1($h, $emLen - self::HASH_LENGTH - 1);
        $maskedDb[0] = chr(ord($maskedDb[0]) & (0xFF >> (8 * $emLen - $emBits)));

        return $maskedDb.$h."\xbc";
    }

    private static function check(string $mHash, string $em, int $emBits): bool
    {
        $emLen = intdiv($emBits + 7, 8);
        if ($emLen < 2 * self::HASH_LENGTH + 2 || strlen($em) !== $emLen || $em[$emLen - 1] !== "\xbc") {
            return false;
        }
        $maskedDb = substr($em, 0, $emLen - self::HASH_LENGTH - 1);
        $h = substr($em, $emLen - self::HASH_LENGTH - 1, self::HASH_LENGTH);
        $topBits = 8 * $emLen - $emBits;
        if ((ord($maskedDb[0]) & (0xFF << (8 - $topBits) & 0xFF)) !== 0) {
            return false;
        }
        $db = $maskedDb ^ self::mgf1($h, strlen($maskedDb));
        $db[0] = chr(ord($db[0]) & (0xFF >> $topBits));
        $psLen = $emLen - 2 * self::HASH_LENGTH - 2;
        if (substr($db, 0, $psLen) !== str_repeat("\0", $psLen) || $db[$psLen] !== "\x01") {
            return false;
        }
        $salt = substr($db, $psLen + 1);

        return hash_equals($h, hash('sha256', str_repeat("\0", 8).$mHash.$salt, true));
    }

    private static function mgf1(string $seed, int $length): string
    {
        $mask = '';
        for ($i = 0; strlen($mask) < $length; $i++) {
            $mask .= hash('sha256', $seed.pack('N', $i), true);
        }

        return substr($mask, 0, $length);
    }
}
