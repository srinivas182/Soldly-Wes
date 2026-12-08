<?php

namespace App\Domain\Geo\Address;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Uses the configured provider and falls back to the next one when it fails or is not set up,
 * so the estimate form keeps working (at suburb level at worst).
 */
class ResilientAddressLookup implements AddressLookup
{
    /**
     * @param  list<AddressLookup>  $providers
     */
    public function __construct(private readonly array $providers) {}

    public function suggest(string $query, int $limit = 8): array
    {
        foreach ($this->providers as $provider) {
            try {
                $results = $provider->suggest($query, $limit);
                if ($results !== []) {
                    return $results;
                }
            } catch (Throwable $e) {
                Log::warning('Address lookup failed, trying the next provider', ['provider' => $provider->name(), 'error' => $e->getMessage()]);
            }
        }

        return [];
    }

    public function find(string $ref): ?AddressSuggestion
    {
        foreach ($this->providers as $provider) {
            try {
                $found = $provider->find($ref);
                if ($found !== null) {
                    return $found;
                }
            } catch (Throwable $e) {
                Log::warning('Address lookup failed, trying the next provider', ['provider' => $provider->name(), 'error' => $e->getMessage()]);
            }
        }

        return null;
    }

    public function name(): string
    {
        return implode('+', array_map(fn (AddressLookup $p) => $p->name(), $this->providers));
    }
}
