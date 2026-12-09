<?php

namespace App\Domain\Messaging;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Twilio's Messages API in the Australian region, and its webhook signatures. */
class TwilioClient
{
    public function configured(): bool
    {
        return (string) config('messaging.twilio.account_sid') !== '' && (string) config('messaging.twilio.auth_token') !== '';
    }

    /**
     * @param  array<string, string>  $params  To, From, Body (or ContentSid and ContentVariables)
     * @return array{sid: string, status: string}
     */
    public function send(array $params): array
    {
        $sid = (string) config('messaging.twilio.account_sid');
        $response = Http::asForm()->timeout(20)->withBasicAuth($sid, (string) config('messaging.twilio.auth_token'))
            ->post(rtrim((string) config('messaging.twilio.base_url'), '/')."/2010-04-01/Accounts/{$sid}/Messages.json", $params + ['StatusCallback' => url('/webhooks/twilio/status')]);
        if (! $response->successful() || ! is_string($response->json('sid'))) {
            throw new RuntimeException('The message could not be sent: '.(string) ($response->json('message') ?? $response->status()));
        }

        return ['sid' => (string) $response->json('sid'), 'status' => (string) $response->json('status', 'queued')];
    }

    /**
     * Twilio signs webhooks with HMAC-SHA1 of the full URL followed by each POST field name and
     * value, sorted by name, using the auth token.
     *
     * @param  array<string, mixed>  $params
     */
    public function validSignature(string $url, array $params, ?string $signature): bool
    {
        $token = (string) config('messaging.twilio.auth_token');
        if ($signature === null || $token === '') {
            return false;
        }
        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.(is_array($value) ? implode('', array_map('strval', $value)) : (string) $value);
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $data, $token, true)), $signature);
    }

    /**
     * @param  array<string, string>  $params
     */
    public static function sign(string $url, array $params, string $token): string
    {
        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.$value;
        }

        return base64_encode(hash_hmac('sha1', $data, $token, true));
    }
}
