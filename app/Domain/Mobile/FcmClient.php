<?php

namespace App\Domain\Mobile;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sprint 15B.2: Firebase Cloud Messaging HTTP v1 (one service for iPhone and Android). The service
 * account JSON is in the server .env as FCM_SERVICE_ACCOUNT (base64); without it push is off.
 */
class FcmClient
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** @return array{project_id: string, client_email: string, private_key: string}|null */
    public function account(): ?array
    {
        $raw = (string) config('services.fcm.service_account');
        if ($raw === '') {
            return null;
        }
        $json = json_decode(str_starts_with(ltrim($raw), '{') ? $raw : (string) base64_decode($raw, true), true);

        return is_array($json) && isset($json['project_id'], $json['client_email'], $json['private_key'])
            ? ['project_id' => (string) $json['project_id'], 'client_email' => (string) $json['client_email'], 'private_key' => (string) $json['private_key']]
            : null;
    }

    public function enabled(): bool
    {
        return $this->account() !== null;
    }

    /**
     * Sends one message. Returns 'sent', 'gone' (the token no longer works: forget it) or 'failed'.
     *
     * @param  array{title: string, body: string, url: string|null}  $message
     */
    public function send(string $token, array $message): string
    {
        $account = $this->account() ?? throw new RuntimeException('Phone push is not set up.');
        $response = Http::withToken($this->accessToken($account))->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$account['project_id']}/messages:send", ['message' => [
                'token' => $token,
                'notification' => ['title' => $message['title'], 'body' => $message['body']],
                'data' => ['url' => (string) ($message['url'] ?? '/dashboard')],
                'android' => ['priority' => 'high'],
                'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
            ]]);
        if ($response->successful()) {
            return 'sent';
        }
        $code = (string) data_get($response->json(), 'error.details.0.errorCode', data_get($response->json(), 'error.status', ''));

        return in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true) || $response->status() === 404 ? 'gone' : 'failed';
    }

    /** @param  array{project_id: string, client_email: string, private_key: string}  $account */
    private function accessToken(array $account): string
    {
        return Cache::remember('fcm:token:'.sha1($account['client_email']), 3000, function () use ($account): string {
            $now = time();
            $segments = [
                self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)),
                self::b64(json_encode(['iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600], JSON_THROW_ON_ERROR)),
            ];
            $signature = '';
            if (! openssl_sign(implode('.', $segments), $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('The Firebase service account key could not sign.');
            }
            $jwt = implode('.', [...$segments, self::b64($signature)]);
            $token = Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt,
            ])->throw()->json('access_token');

            return is_string($token) ? $token : throw new RuntimeException('Firebase gave no access token.');
        });
    }

    private static function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
