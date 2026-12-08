<?php

namespace App\Domain\Geo\Address;

/**
 * One address (or suburb) offered while someone types. `ref` identifies it for the provider
 * that suggested it; `suburbId` links it to our suburbs table when known.
 */
final readonly class AddressSuggestion
{
    public function __construct(
        public string $label,
        public string $ref,
        public ?string $streetAddress,
        public string $suburb,
        public string $state,
        public string $postcode,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?int $suburbId = null,
    ) {}

    public function isStreetAddress(): bool
    {
        return $this->streetAddress !== null && $this->streetAddress !== '';
    }

    /**
     * @return array{label: string, ref: string, street_address: string|null, suburb: string, state: string, postcode: string, is_street_address: bool}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'ref' => $this->ref,
            'street_address' => $this->streetAddress,
            'suburb' => $this->suburb,
            'state' => $this->state,
            'postcode' => $this->postcode,
            'is_street_address' => $this->isStreetAddress(),
        ];
    }
}
