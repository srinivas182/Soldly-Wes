<?php

namespace App\Domain\Inbox\Email;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Checks that a message really came from Amazon SNS: the signing certificate must be served by
 * sns.<region>.amazonaws.com over https, and the signature must match SNS's canonical string.
 */
class SnsVerifier
{
    private const KEYS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /**
     * @param  array<string, mixed>  $message
     */
    public function verify(array $message): bool
    {
        $type = (string) ($message['Type'] ?? '');
        $certUrl = (string) ($message['SigningCertURL'] ?? '');
        $signature = base64_decode((string) ($message['Signature'] ?? ''), true);
        if (! isset(self::KEYS[$type]) || $signature === false || ! self::isAmazonUrl($certUrl) || ! str_ends_with((string) parse_url($certUrl, PHP_URL_PATH), '.pem')) {
            return false;
        }

        $string = '';
        foreach (self::KEYS[$type] as $key) {
            if (isset($message[$key])) {
                $string .= $key."\n".$message[$key]."\n";
            }
        }
        $cert = Cache::remember('sns-cert:'.sha1($certUrl), 3600, function () use ($certUrl): string {
            $response = Http::timeout(10)->get($certUrl);

            return $response->successful() ? $response->body() : '';
        });
        $key = $cert !== '' ? openssl_pkey_get_public($cert) : false;
        if ($key === false) {
            return false;
        }
        $algorithm = ($message['SignatureVersion'] ?? '1') === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        return openssl_verify($string, $signature, $key, $algorithm) === 1;
    }

    public static function isAmazonUrl(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https' && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com$/', (string) ($parts['host'] ?? '')) === 1;
    }
}
