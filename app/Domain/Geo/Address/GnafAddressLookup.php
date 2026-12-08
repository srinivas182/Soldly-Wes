<?php

namespace App\Domain\Geo\Address;

use App\Domain\Shared\Search\Meilisearch;

/**
 * Street addresses from G-NAF, the national address file (open data, CC BY 4.0), loaded into
 * our own Meilisearch index by `soldly:gnaf:import`. No per-lookup fees, and the data stays
 * in Australia.
 */
class GnafAddressLookup implements AddressLookup
{
    public function __construct(
        private readonly Meilisearch $meili,
        private readonly SuburbMatcher $suburbs,
    ) {}

    public function suggest(string $query, int $limit = 8): array
    {
        if (mb_strlen(trim($query)) < 3) {
            return [];
        }

        $hits = $this->meili->search($this->index(), $query, ['limit' => $limit]);

        return array_values(array_filter(array_map(fn (array $hit) => $this->toSuggestion($hit), $hits)));
    }

    public function find(string $ref): ?AddressSuggestion
    {
        if (! str_starts_with($ref, 'gnaf:')) {
            return null;
        }

        $doc = $this->meili->document($this->index(), substr($ref, 5));

        return $doc !== null ? $this->toSuggestion($doc) : null;
    }

    public function name(): string
    {
        return 'gnaf';
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function toSuggestion(array $doc): ?AddressSuggestion
    {
        $id = $doc['id'] ?? null;
        $street = $doc['street_address'] ?? null;
        $suburb = $doc['locality'] ?? null;
        $state = $doc['state'] ?? null;
        $postcode = $doc['postcode'] ?? null;

        if (! is_string($id) || ! is_string($street) || ! is_string($suburb) || ! is_string($state) || ! is_string($postcode)) {
            return null;
        }

        return new AddressSuggestion(
            label: "{$street}, {$suburb} {$state} {$postcode}",
            ref: 'gnaf:'.$id,
            streetAddress: $street,
            suburb: $suburb,
            state: $state,
            postcode: $postcode,
            latitude: is_numeric($doc['latitude'] ?? null) ? (float) $doc['latitude'] : null,
            longitude: is_numeric($doc['longitude'] ?? null) ? (float) $doc['longitude'] : null,
            suburbId: $this->suburbs->match($suburb, $state, $postcode),
        );
    }

    private function index(): string
    {
        return (string) config('valuation.address.gnaf_index');
    }
}
