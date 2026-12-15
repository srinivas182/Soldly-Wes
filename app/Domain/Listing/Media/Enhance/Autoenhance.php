<?php

namespace App\Domain\Listing\Media\Enhance;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The Autoenhance API (Sprint 44.1): register an image with its settings, upload the bytes to the address it gives,
 * then fetch the enhanced JPEG (202 while still working, 422 if it failed).
 */
class Autoenhance
{
    public function available(): bool
    {
        return (string) config('listing.autoenhance.key') !== '';
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return string the image id
     */
    public function submit(string $name, string $jpeg, array $settings): string
    {
        $created = $this->client()->post('/v3/images/', ['image_name' => $name, 'contentType' => 'image/jpeg', ...$settings]);
        if (! $created->successful()) {
            throw new RuntimeException('Autoenhance refused the photo ('.$created->status().').');
        }
        $id = (string) $created->json('image_id');
        $upload = (string) ($created->json('upload_url') ?? $created->json('s3PutObjectUrl') ?? $created->json('upload_file_url') ?? '');
        if ($id === '' || ! str_starts_with($upload, 'https://')) {
            throw new RuntimeException('Autoenhance did not give an upload address.');
        }
        $put = Http::timeout(60)->withBody($jpeg, 'image/jpeg')->put($upload);
        if (! $put->successful()) {
            throw new RuntimeException('The photo could not be uploaded to Autoenhance ('.$put->status().').');
        }

        return $id;
    }

    /**
     * @return array{state: 'working'}|array{state: 'failed', reason: string}|array{state: 'ready', bytes: string}
     */
    public function result(string $imageId): array
    {
        $response = $this->client()->timeout(60)->get('/v3/images/'.rawurlencode($imageId).'/enhanced', ['format' => 'jpeg', 'quality' => 90]);
        if ($response->status() === 202) {
            return ['state' => 'working'];
        }
        if ($response->status() === 422 || $response->status() === 404) {
            return ['state' => 'failed', 'reason' => 'Autoenhance could not enhance this photo.'];
        }
        if (! $response->successful() || $response->body() === '') {
            throw new RuntimeException('Autoenhance did not answer ('.$response->status().').');
        }

        return ['state' => 'ready', 'bytes' => $response->body()];
    }

    /** True when the key is accepted (an unknown image is "not found", a bad key is refused). */
    public function keyWorks(): bool
    {
        $status = $this->client()->get('/v3/images/soldly-connection-test')->status();

        return ! in_array($status, [401, 403], true);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('listing.autoenhance.base'), '/'))->withHeaders(['x-api-key' => (string) config('listing.autoenhance.key')])
            ->acceptJson()->timeout(30)->withOptions(['allow_redirects' => true]);
    }
}
