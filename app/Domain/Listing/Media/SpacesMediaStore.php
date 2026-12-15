<?php

namespace App\Domain\Listing\Media;

use App\Domain\Shared\Aws\SignatureV4;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * DigitalOcean Spaces (S3 protocol) in Sydney. Objects are private; buyers and sellers see them
 * through pre-signed links.
 */
class SpacesMediaStore implements MediaStore
{
    private readonly SignatureV4 $signer;

    public function __construct(
        private readonly string $bucket,
        private readonly string $region,
        string $key,
        string $secret,
        private readonly string $endpoint = '',
    ) {
        $this->signer = new SignatureV4($key, $secret, $region, 's3');
    }

    public function name(): string
    {
        return 'spaces';
    }

    public function put(string $path, string $contents, string $mime): void
    {
        $url = $this->objectUrl($path);
        $headers = $this->signer->headers('PUT', $url, ['content-type' => $mime, 'x-amz-acl' => 'private'], $contents);
        $response = Http::withHeaders($headers)->withBody($contents, $mime)->put($url);
        if ($response->failed()) {
            throw new RuntimeException("Could not store {$path} ({$response->status()}).");
        }
    }

    /** Store a file anyone may read (Academy videos, Sprint 42.4), so the Spaces CDN can serve it. */
    public function putPublic(string $path, string $contents, string $mime): void
    {
        $url = $this->objectUrl($path);
        $headers = $this->signer->headers('PUT', $url, ['content-type' => $mime, 'x-amz-acl' => 'public-read', 'cache-control' => 'public, max-age=31536000, immutable'], $contents);
        $response = Http::withHeaders($headers)->withBody($contents, $mime)->timeout(300)->put($url);
        if ($response->failed()) {
            throw new RuntimeException("Could not store {$path} ({$response->status()}).");
        }
    }

    public function get(string $path): ?string
    {
        $url = $this->objectUrl($path);
        $response = Http::withHeaders($this->signer->headers('GET', $url, [], ''))->get($url);

        return $response->successful() ? $response->body() : null;
    }

    public function delete(string $path): void
    {
        $url = $this->objectUrl($path);
        Http::withHeaders($this->signer->headers('DELETE', $url, [], ''))->delete($url);
    }

    public function url(string $path, int $minutes = 60): string
    {
        return $this->signer->presign($this->objectUrl($path), $minutes * 60);
    }

    private function objectUrl(string $path): string
    {
        $base = $this->endpoint !== '' ? rtrim($this->endpoint, '/') : "https://{$this->bucket}.{$this->region}.digitaloceanspaces.com";
        $encoded = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return $base.'/'.$encoded;
    }
}
