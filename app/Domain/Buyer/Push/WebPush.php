<?php

namespace App\Domain\Buyer\Push;

use App\Domain\Buyer\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Web push for instant alerts, written in-house on PHP's OpenSSL like the Sprint 7 crypto:
 * message encryption by RFC 8291 (aes128gcm, RFC 8188) and VAPID sign-in by RFC 8292 (an ES256
 * JWT). No third-party package. Subscriptions that the push service says are gone are deleted.
 */
class WebPush
{
    private const EC_PRIVATE_PREFIX = '30770201010420';

    private const EC_PRIVATE_MIDDLE = 'a00a06082a8648ce3d030107a144034200';

    private const EC_PUBLIC_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public function configured(): bool
    {
        return (string) config('buyers.push.public_key') !== '' && (string) config('buyers.push.private_key') !== '';
    }

    public function publicKey(): string
    {
        return (string) config('buyers.push.public_key');
    }

    /**
     * A new VAPID key pair: base64url public key (65 bytes, uncompressed) and private key (32 bytes).
     *
     * @return array{public: string, private: string}
     */
    public static function generateKeys(): array
    {
        [$private, $public] = self::newKeyPair();

        return ['public' => self::b64($public), 'private' => self::b64($private)];
    }

    /**
     * Sends one message. Returns true when the push service accepted it; false when the
     * subscription is gone (it is then deleted) or the send failed.
     *
     * @param  array{title: string, body: string, url: string, tag?: string}  $message
     */
    public function send(PushSubscription $subscription, array $message): bool
    {
        if (! $this->configured()) {
            return false;
        }

        try {
            $body = self::encrypt(
                (string) json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                self::unb64($subscription->p256dh),
                self::unb64($subscription->auth),
            );
            $response = Http::withHeaders([
                'Authorization' => $this->authorization($subscription->endpoint),
                'Content-Encoding' => 'aes128gcm',
                'Content-Type' => 'application/octet-stream',
                'TTL' => (string) config('buyers.push.ttl', 86400),
                'Urgency' => 'normal',
            ])->timeout(10)->withBody($body, 'application/octet-stream')->post($subscription->endpoint);
        } catch (Throwable $e) {
            Log::warning('Web push failed', ['subscription' => $subscription->id, 'error' => $e->getMessage()]);

            return false;
        }

        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return false;
        }
        if (! $response->successful()) {
            Log::warning('Web push refused', ['subscription' => $subscription->id, 'status' => $response->status()]);

            return false;
        }
        $subscription->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    /** The VAPID Authorization header for a push service (RFC 8292). */
    public function authorization(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $audience = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
        $header = self::b64((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::b64((string) json_encode(['aud' => $audience, 'exp' => now()->addHours(12)->getTimestamp(), 'sub' => (string) config('buyers.push.subject')], JSON_UNESCAPED_SLASHES));
        $input = $header.'.'.$claims;

        $public = self::unb64($this->publicKey());
        $key = openssl_pkey_get_private(self::privatePem(self::unb64((string) config('buyers.push.private_key')), $public));
        if ($key === false || ! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The VAPID private key could not be used.');
        }

        return 'vapid t='.$input.'.'.self::b64(self::derToRaw((string) $der)).', k='.$this->publicKey();
    }

    /**
     * Encrypts a message for one browser (RFC 8291, one aes128gcm record).
     *
     * @param  string  $uaPublic  the browser's 65-byte public key
     * @param  string  $authSecret  the browser's 16-byte auth secret
     * @param  array{0: string, 1: string}|null  $ephemeral  [private, public] for tests
     */
    public static function encrypt(string $payload, string $uaPublic, string $authSecret, ?array $ephemeral = null, ?string $salt = null): string
    {
        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            throw new RuntimeException('The push subscription keys are not valid.');
        }
        [$asPrivate, $asPublic] = $ephemeral ?? self::newKeyPair();
        $salt ??= random_bytes(16);

        $secret = self::sharedSecret($asPrivate, $asPublic, $uaPublic);
        $prkKey = hash_hmac('sha256', $secret, $authSecret, true);
        $ikm = hash_hmac('sha256', "WebPush: info\0".$uaPublic.$asPublic."\x01", $prkKey, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('The push message could not be encrypted.');
        }

        return $salt.pack('N', 4096).chr(65).$asPublic.$cipher.$tag;
    }

    /**
     * Decrypts a message (what the browser does). Used to test encryption end to end.
     */
    public static function decrypt(string $body, string $uaPrivate, string $uaPublic, string $authSecret): string
    {
        $salt = substr($body, 0, 16);
        $idLength = ord($body[20]);
        $asPublic = substr($body, 21, $idLength);
        $data = substr($body, 21 + $idLength);

        $secret = self::sharedSecret($uaPrivate, $uaPublic, $asPublic);
        $prkKey = hash_hmac('sha256', $secret, $authSecret, true);
        $ikm = hash_hmac('sha256', "WebPush: info\0".$uaPublic.$asPublic."\x01", $prkKey, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $plain = openssl_decrypt(substr($data, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($data, -16));
        if ($plain === false) {
            throw new RuntimeException('The push message could not be decrypted.');
        }

        return rtrim($plain, "\x00\x02");
    }

    /** @return array{0: string, 1: string} [32-byte private, 65-byte public] */
    public static function newKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $details = $key !== false ? openssl_pkey_get_details($key) : false;
        if ($details === false || ! isset($details['ec']['d'], $details['ec']['x'], $details['ec']['y'])) {
            throw new RuntimeException('An EC key could not be made.');
        }

        return [
            str_pad((string) $details['ec']['d'], 32, "\0", STR_PAD_LEFT),
            "\x04".str_pad((string) $details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad((string) $details['ec']['y'], 32, "\0", STR_PAD_LEFT),
        ];
    }

    private static function sharedSecret(string $private, string $public, string $peerPublic): string
    {
        $ours = openssl_pkey_get_private(self::privatePem($private, $public));
        $theirs = openssl_pkey_get_public(self::publicPem($peerPublic));
        $secret = $ours !== false && $theirs !== false ? openssl_pkey_derive($theirs, $ours, 32) : false;
        if ($secret === false) {
            throw new RuntimeException('The push key exchange failed.');
        }

        return str_pad($secret, 32, "\0", STR_PAD_LEFT);
    }

    public static function privatePem(string $private, string $public): string
    {
        $der = hex2bin(self::EC_PRIVATE_PREFIX).$private.hex2bin(self::EC_PRIVATE_MIDDLE).$public;

        return "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
    }

    public static function publicPem(string $public): string
    {
        $der = hex2bin(self::EC_PUBLIC_PREFIX).$public;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** An ECDSA signature from OpenSSL's DER form to the 64-byte r||s form JWTs use. */
    public static function derToRaw(string $der): string
    {
        $offset = 2;
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $int = substr($der, $offset + 2, $length);
            $parts[] = str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }

    /** The 64-byte r||s form back to DER (to check a signature with OpenSSL). */
    public static function rawToDer(string $raw): string
    {
        $int = function (string $v): string {
            $v = ltrim($v, "\0");
            if ($v === '' || ord($v[0]) > 0x7F) {
                $v = "\0".$v;
            }

            return "\x02".chr(strlen($v)).$v;
        };
        $body = $int(substr($raw, 0, 32)).$int(substr($raw, 32, 32));

        return "\x30".chr(strlen($body)).$body;
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        $decoded = base64_decode(strtr($text, '-_', '+/').str_repeat('=', (4 - strlen($text) % 4) % 4), true);

        return $decoded === false ? '' : $decoded;
    }
}
