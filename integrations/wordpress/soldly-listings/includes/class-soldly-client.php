<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Talks to SoldSolo's Listings API v2 with the key made on SoldSolo's "Your website" page
 * (wp_<client id>.<secret>). Nothing else is sent anywhere.
 */
class Soldly_Client
{
    public const API = 'https://soldsolo.com.au/api/v2';

    /**
     * Split a WordPress key into the client ID and secret.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function parse_key(string $key): ?array
    {
        $key = trim($key);
        if (! preg_match('/^wp_(cl_[a-z0-9]{24})\.(sk_[A-Za-z0-9]{48})$/', $key, $m)) {
            return null;
        }

        return [$m[1], $m[2]];
    }

    public static function base(): string
    {
        $base = (string) get_option('soldly_api_base', '');

        return $base !== '' ? rtrim($base, '/') : self::API;
    }

    /** A one-hour token, kept until it is nearly up. */
    public static function token(): ?string
    {
        $cached = get_transient('soldly_token');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $parts = self::parse_key((string) get_option('soldly_key', ''));
        if ($parts === null) {
            return null;
        }
        $response = wp_remote_post(self::base().'/oauth/token', [
            'timeout' => 15,
            'headers' => ['Authorization' => 'Basic '.base64_encode($parts[0].':'.$parts[1]), 'Accept' => 'application/json'],
            'body' => ['grant_type' => 'client_credentials'],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($body) || ! is_string($body['access_token'] ?? null)) {
            return null;
        }
        set_transient('soldly_token', $body['access_token'], max(60, (int) ($body['expires_in'] ?? 3600) - 120));

        return $body['access_token'];
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array{status: int, body: mixed}|null
     */
    public static function request(string $method, string $path, ?array $json = null): ?array
    {
        $token = self::token();
        if ($token === null) {
            return null;
        }
        $args = ['method' => $method, 'timeout' => 20, 'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']];
        if ($json !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['headers']['Idempotency-Key'] = 'wp-'.md5($path.wp_json_encode($json));
            $args['body'] = wp_json_encode($json);
        }
        $response = wp_remote_request(self::base().$path, $args);
        if (is_wp_error($response)) {
            return null;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 401) {
            delete_transient('soldly_token');
        }

        return ['status' => $code, 'body' => json_decode((string) wp_remote_retrieve_body($response), true)];
    }

    /** Check a webhook's Soldly-Signature header (t=TIMESTAMP,v1=HMAC) against the body. */
    public static function verify(string $header, string $body, string $secret, ?int $now = null): bool
    {
        if ($secret === '' || ! preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $m)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $m[1]) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2]);
    }
}
