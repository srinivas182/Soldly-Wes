<?php

namespace App\Domain\Geo\Address;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\SuburbSearch;

/**
 * Suburbs only, from our own suburbs table. Used locally and as the fallback when the street
 * address provider is unavailable: people can still get a suburb-level answer.
 */
class SuburbAddressLookup implements AddressLookup
{
    public function __construct(private readonly SuburbSearch $search) {}

    public function suggest(string $query, int $limit = 8): array
    {
        return array_values($this->search->search($query, $limit)->map(fn (Suburb $s) => $this->toSuggestion($s))->all());
    }

    public function find(string $ref): ?AddressSuggestion
    {
        if (preg_match('/^suburb:(\d+)$/', $ref, $m) !== 1) {
            return null;
        }

        $suburb = Suburb::query()->find((int) $m[1]);

        return $suburb !== null ? $this->toSuggestion($suburb) : null;
    }

    public function name(): string
    {
        return 'suburbs';
    }

    private function toSuggestion(Suburb $suburb): AddressSuggestion
    {
        return new AddressSuggestion(
            label: $suburb->label(),
            ref: 'suburb:'.$suburb->id,
            streetAddress: null,
            suburb: $suburb->name,
            state: $suburb->state,
            postcode: $suburb->postcode,
            latitude: $suburb->latitude !== null ? (float) $suburb->latitude : null,
            longitude: $suburb->longitude !== null ? (float) $suburb->longitude : null,
            suburbId: $suburb->id,
        );
    }
}
