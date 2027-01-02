<?php

namespace App\Domain\Messaging;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Plivo's API (Sprint 73.1): Australian mobile numbers for private sellers, texts, a call's length, and its webhook
 * signatures (V3). Plivo writes numbers without the plus (61491570156); SoldSolo keeps +61 and converts here.
 */
class PlivoClient
{
    public function configured(): bool
    {
        return (string) config('messaging.plivo.auth_id') !== '' && (string) config('messaging.plivo.auth_token') !== '';
    }

    /** @return array{sid: string, status: string} */
    public function send(string $to, string $from, string $body, ?string $statusUrl = null): array
    {
        $response = $this->http()->post($this->base().'/Message/', array_filter(['src' => self::bare($from), 'dst' => self::bare($to), 'text' => $body, 'url' => $statusUrl, 'method' => $statusUrl !== null ? 'POST' : null]));
        $id = $response->json('message_uuid.0');
        if (! $response->successful() || ! is_string($id)) {
            throw new RuntimeException('The message could not be sent: '.(string) ($response->json('error') ?? $response->status()));
        }

        return ['sid' => $id, 'status' => 'queued'];
    }

    /**
     * Buys an Australian mobile number for a listing and links it to SoldSolo's Plivo application, whose answer,
     * hangup and message URLs point at SoldSolo.
     *
     * @return array{sid: string, number: string}
     */
    public function buyNumber(): array
    {
        $found = $this->http()->get($this->base().'/PhoneNumber/', ['country_iso' => 'AU', 'type' => 'mobile', 'services' => 'voice,sms', 'limit' => 1])->json('objects.0.number');
        if (! is_string($found)) {
            throw new RuntimeException('No Australian numbers are available to buy right now.');
        }
        $bought = $this->http()->post($this->base().'/PhoneNumber/'.$found.'/', array_filter([
            'app_id' => (string) config('messaging.plivo.app_id'), 'compliance_application_id' => config('messaging.plivo.compliance_id'),
        ]));
        if (! $bought->successful()) {
            throw new RuntimeException('The number could not be bought: '.(string) ($bought->json('error') ?? $bought->status()));
        }
        $number = (string) ($bought->json('numbers.0.number') ?? $found);

        return ['sid' => $number, 'number' => '+'.self::bare($number)];
    }

    public function releaseNumber(string $number): void
    {
        $this->http()->delete($this->base().'/Number/'.self::bare($number).'/');
    }

    /** How long the seller's leg of a call lasted, from Plivo's call record (its Dial action has no duration). */
    public function callSeconds(string $callUuid): int
    {
        if ($callUuid === '') {
            return 0;
        }
        $record = $this->http()->get($this->base().'/Call/'.rawurlencode($callUuid).'/');

        return $record->successful() ? (int) ($record->json('bill_duration') ?? $record->json('call_duration') ?? 0) : 0;
    }

    /** @return array<string, mixed>|null */
    public function account(): ?array
    {
        $response = $this->http()->get($this->base().'/');

        return $response->successful() ? (array) $response->json() : null;
    }

    /** @return array<string, mixed>|null */
    public function number(string $number): ?array
    {
        $response = $this->http()->get($this->base().'/Number/'.self::bare($number).'/');

        return $response->successful() ? (array) $response->json() : null;
    }

    /** @return array<string, mixed>|null */
    public function application(string $appId): ?array
    {
        $response = $this->http()->get($this->base().'/Application/'.rawurlencode($appId).'/');

        return $response->successful() ? (array) $response->json() : null;
    }

    /**
     * Plivo's V3 signature: HMAC-SHA256 of the URL, ".", the POST fields sorted by name (name and value run together),
     * "." and the nonce, with the auth token, Base64. The header may carry several signatures, comma-separated.
     *
     * @param  array<string, mixed>  $params
     */
    public function validSignature(string $url, array $params, ?string $signatures, ?string $nonce): bool
    {
        $token = (string) config('messaging.plivo.auth_token');
        if ($signatures === null || $nonce === null || $token === '') {
            return false;
        }
        $expected = self::sign($url, $params, $nonce, $token);
        foreach (explode(',', $signatures) as $one) {
            if (hash_equals($expected, trim($one))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Plivo's V2 signature, which its messaging webhooks send: HMAC-SHA256 of the URL without its query and the nonce.
     */
    public function validSignatureV2(string $url, ?string $signatures, ?string $nonce): bool
    {
        $token = (string) config('messaging.plivo.auth_token');
        if ($signatures === null || $nonce === null || $token === '') {
            return false;
        }
        $expected = self::signV2($url, $nonce, $token);
        foreach (explode(',', $signatures) as $one) {
            if (hash_equals($expected, trim($one))) {
                return true;
            }
        }

        return false;
    }

    public static function signV2(string $url, string $nonce, string $token): string
    {
        return base64_encode(hash_hmac('sha256', strtok($url, '?').$nonce, $token, true));
    }

    /** @param array<string, mixed> $params */
    public static function sign(string $url, array $params, string $nonce, string $token): string
    {
        ksort($params, SORT_STRING);
        $fields = '';
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $values = array_map('strval', $value);
                sort($values, SORT_STRING);
                foreach ($values as $v) {
                    $fields .= $key.$v;
                }
            } else {
                $fields .= $key.(string) $value;
            }
        }

        return base64_encode(hash_hmac('sha256', $url.'.'.$fields.'.'.$nonce, $token, true));
    }

    /** 61491570156 from +61 491 570 156. */
    public static function bare(string $number): string
    {
        return (string) preg_replace('/\D/', '', $number);
    }

    private function base(): string
    {
        return rtrim((string) config('messaging.plivo.base_url'), '/').'/v1/Account/'.rawurlencode((string) config('messaging.plivo.auth_id'));
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->acceptJson()->asJson()->withBasicAuth((string) config('messaging.plivo.auth_id'), (string) config('messaging.plivo.auth_token'));
    }
}
