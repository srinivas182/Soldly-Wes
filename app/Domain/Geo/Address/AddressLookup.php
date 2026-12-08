<?php

namespace App\Domain\Geo\Address;

/**
 * Suggests Australian addresses as people type, and turns a chosen suggestion back into an
 * address. Implementations: G-NAF in our own search (default for production), Addressfinder,
 * and suburbs only (no street addresses; local development and fallback).
 */
interface AddressLookup
{
    /**
     * @return list<AddressSuggestion>
     */
    public function suggest(string $query, int $limit = 8): array;

    public function find(string $ref): ?AddressSuggestion;

    public function name(): string;
}
