<?php

namespace App\Domain\Messaging;

use App\Domain\Cells\Cell;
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
            ->post(rtrim((string) config('messaging.twilio.base_url'), '/')."/2010-04-01/Accounts/{$sid}/Messages.json", $params + ['StatusCallback' => Cell::tagUrl(url('/webhooks/twilio/status'))]);
        if (! $response->successful() || ! is_string($response->json('sid'))) {
            throw new RuntimeException('The message could not be sent: '.(string) ($response->json('message') ?? $response->status()));
        }

        return ['sid' => (string) $response->json('sid'), 'status' => (string) $response->json('status', 'queued')];
    }

    /**
     * Buys an Australian mobile number for a listing's phone line (Sprint 16.2), pointing its calls
     * at SoldSolo. Australian numbers need the regulatory bundle and address on file.
     *
     * @return array{sid: string, number: string}
     */
    public function buyVoiceNumber(string $voiceUrl, string $statusUrl, ?string $smsUrl = null): array
    {
        $sid = (string) config('messaging.twilio.account_sid');
        $base = rtrim((string) config('messaging.twilio.base_url'), '/')."/2010-04-01/Accounts/{$sid}";
        $auth = [$sid, (string) config('messaging.twilio.auth_token')];
        $available = Http::timeout(20)->withBasicAuth(...$auth)->get("{$base}/AvailablePhoneNumbers/AU/Mobile.json", array_filter(['VoiceEnabled' => 'true', 'SmsEnabled' => $smsUrl !== null ? 'true' : null, 'PageSize' => 1]))->json('available_phone_numbers.0.phone_number');
        if (! is_string($available)) {
            throw new RuntimeException('No Australian numbers are available to buy right now.');
        }
        $bought = Http::asForm()->timeout(20)->withBasicAuth(...$auth)->post("{$base}/IncomingPhoneNumbers.json", array_filter([
            'PhoneNumber' => $available, 'VoiceUrl' => Cell::tagUrl($voiceUrl), 'VoiceMethod' => 'POST', 'StatusCallback' => Cell::tagUrl($statusUrl),
            'SmsUrl' => $smsUrl !== null ? Cell::tagUrl($smsUrl) : null, 'SmsMethod' => $smsUrl !== null ? 'POST' : null, // Sprint 71.5: private sellers' texts
            'BundleSid' => config('messaging.voice.bundle_sid'), 'AddressSid' => config('messaging.voice.address_sid'),
        ]));
        if (! $bought->successful() || ! is_string($bought->json('sid'))) {
            throw new RuntimeException('The number could not be bought: '.(string) ($bought->json('message') ?? $bought->status()));
        }

        return ['sid' => (string) $bought->json('sid'), 'number' => (string) ($bought->json('phone_number') ?? $available)];
    }

    /**
     * Buys an Australian mobile number for an agent's own two-way texts (Sprint 33.6), with texts
     * coming to SoldSolo's inbox. Australian numbers need the regulatory bundle and address on file.
     *
     * @return array{sid: string, number: string}
     */
    public function buySmsNumber(string $smsUrl): array
    {
        $sid = (string) config('messaging.twilio.account_sid');
        $base = rtrim((string) config('messaging.twilio.base_url'), '/')."/2010-04-01/Accounts/{$sid}";
        $auth = [$sid, (string) config('messaging.twilio.auth_token')];
        $available = Http::timeout(20)->withBasicAuth(...$auth)->get("{$base}/AvailablePhoneNumbers/AU/Mobile.json", ['SmsEnabled' => 'true', 'PageSize' => 1])->json('available_phone_numbers.0.phone_number');
        if (! is_string($available)) {
            throw new RuntimeException('No Australian mobile numbers are available to buy right now.');
        }
        $bought = Http::asForm()->timeout(20)->withBasicAuth(...$auth)->post("{$base}/IncomingPhoneNumbers.json", array_filter([
            'PhoneNumber' => $available, 'SmsUrl' => Cell::tagUrl($smsUrl), 'SmsMethod' => 'POST',
            'BundleSid' => config('messaging.voice.bundle_sid'), 'AddressSid' => config('messaging.voice.address_sid'),
        ]));
        if (! $bought->successful() || ! is_string($bought->json('sid'))) {
            throw new RuntimeException('The number could not be bought: '.(string) ($bought->json('message') ?? $bought->status()));
        }

        return ['sid' => (string) $bought->json('sid'), 'number' => (string) ($bought->json('phone_number') ?? $available)];
    }

    /** Gives a listing's number back to Twilio once the listing has been closed long enough. */
    public function releaseNumber(string $numberSid): void
    {
        $sid = (string) config('messaging.twilio.account_sid');
        Http::timeout(20)->withBasicAuth($sid, (string) config('messaging.twilio.auth_token'))
            ->delete(rtrim((string) config('messaging.twilio.base_url'), '/')."/2010-04-01/Accounts/{$sid}/IncomingPhoneNumbers/{$numberSid}.json");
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
