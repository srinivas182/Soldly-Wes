<?php

namespace App\Domain\Shared\Search;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Minimal Meilisearch client over its HTTP API (search, fetch and add documents). Used for the
 * G-NAF address index.
 */
class Meilisearch
{
    public function configured(): bool
    {
        return $this->host() !== '';
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    public function search(string $index, string $query, array $options = []): array
    {
        $response = $this->client()->post("/indexes/{$index}/search", ['q' => $query, ...$options]);
        $response->throw();

        $hits = $response->json('hits');
        $documents = [];

        foreach (is_array($hits) ? $hits : [] as $hit) {
            if (is_array($hit)) {
                /** @var array<string, mixed> $hit */
                $documents[] = $hit;
            }
        }

        return $documents;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function document(string $index, string $id): ?array
    {
        $response = $this->client()->get("/indexes/{$index}/documents/".rawurlencode($id));

        if ($response->status() === 404) {
            return null;
        }

        $response->throw();
        /** @var array<string, mixed>|null $doc */
        $doc = $response->json();

        return is_array($doc) ? $doc : null;
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    public function addDocuments(string $index, array $documents, string $primaryKey = 'id'): void
    {
        $this->client()->post("/indexes/{$index}/documents?primaryKey={$primaryKey}", $documents)->throw();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function updateSettings(string $index, array $settings): void
    {
        $this->client()->patch("/indexes/{$index}/settings", $settings)->throw();
    }

    private function client(): PendingRequest
    {
        $request = Http::baseUrl($this->host())->acceptJson()->timeout(5);
        $key = config('valuation.meilisearch.key');

        return is_string($key) && $key !== '' ? $request->withToken($key) : $request;
    }

    private function host(): string
    {
        $host = config('valuation.meilisearch.host');

        return is_string($host) ? rtrim($host, '/') : '';
    }
}
