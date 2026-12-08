<?php

namespace App\Domain\Shared\Aws;

use Illuminate\Support\Carbon;

/**
 * AWS Signature Version 4, used for DigitalOcean Spaces (S3 protocol) and Amazon Bedrock.
 * Written in-house because Composer packages cannot be installed in the build environment;
 * checked against the AWS test vectors in the test suite.
 */
final class SignatureV4
{
    public function __construct(
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly string $region,
        private readonly string $service,
    ) {}

    /**
     * Headers to send with a request, including Authorization.
     *
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    public function headers(string $method, string $url, array $headers, string $body, ?Carbon $now = null): array
    {
        $now ??= Carbon::now('UTC');
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '/');
        parse_str((string) ($parts['query'] ?? ''), $query);

        $amzDate = $now->copy()->utc()->format('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $payloadHash = hash('sha256', $body);

        $headers = array_change_key_case($headers + ['host' => $host, 'x-amz-date' => $amzDate], CASE_LOWER);
        if ($this->service === 's3') {
            $headers['x-amz-content-sha256'] = $payloadHash;
        }
        ksort($headers);

        $canonicalHeaders = '';
        foreach ($headers as $name => $value) {
            $canonicalHeaders .= $name.':'.trim(preg_replace('/\s+/', ' ', $value) ?? '')."\n";
        }
        $signedHeaders = implode(';', array_keys($headers));

        $canonical = implode("\n", [
            strtoupper($method),
            $this->canonicalPath($path),
            $this->canonicalQuery($query),
            $canonicalHeaders,
            $signedHeaders,
            $payloadHash,
        ]);

        $scope = "{$date}/{$this->region}/{$this->service}/aws4_request";
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonical)]);
        $signature = hash_hmac('sha256', $toSign, $this->signingKey($date));

        unset($headers['host']);
        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        return $headers;
    }

    /** A pre-signed GET URL that works for $seconds without any headers (S3 and Spaces). */
    public function presign(string $url, int $seconds, ?Carbon $now = null): string
    {
        $now ??= Carbon::now('UTC');
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '/');
        $amzDate = $now->copy()->utc()->format('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $scope = "{$date}/{$this->region}/{$this->service}/aws4_request";

        $query = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => "{$this->accessKey}/{$scope}",
            'X-Amz-Date' => $amzDate,
            'X-Amz-Expires' => (string) $seconds,
            'X-Amz-SignedHeaders' => 'host',
        ];

        $canonical = implode("\n", ['GET', $this->canonicalPath($path), $this->canonicalQuery($query), "host:{$host}\n", 'host', 'UNSIGNED-PAYLOAD']);
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonical)]);
        $query['X-Amz-Signature'] = hash_hmac('sha256', $toSign, $this->signingKey($date));

        return ($parts['scheme'] ?? 'https').'://'.$host.$path.'?'.$this->canonicalQuery($query);
    }

    private function signingKey(string $date): string
    {
        $key = hash_hmac('sha256', $date, 'AWS4'.$this->secretKey, true);
        $key = hash_hmac('sha256', $this->region, $key, true);
        $key = hash_hmac('sha256', $this->service, $key, true);

        return hash_hmac('sha256', 'aws4_request', $key, true);
    }

    private function canonicalPath(string $path): string
    {
        if ($this->service === 's3') {
            return implode('/', array_map(fn (string $segment) => rawurlencode(rawurldecode($segment)), explode('/', $path)));
        }

        // Other services encode each segment twice.
        return implode('/', array_map(fn (string $segment) => rawurlencode(rawurlencode(rawurldecode($segment))), explode('/', $path)));
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    private function canonicalQuery(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            $pairs[rawurlencode((string) $key)] = rawurlencode(is_scalar($value) ? (string) $value : '');
        }
        ksort($pairs);

        return implode('&', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($pairs), $pairs));
    }
}
