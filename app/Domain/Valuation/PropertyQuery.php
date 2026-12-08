<?php

namespace App\Domain\Valuation;

use App\Domain\Geo\Address\AddressSuggestion;

/**
 * The property someone wants an estimate for: the chosen address plus the details they gave.
 */
final readonly class PropertyQuery
{
    public function __construct(
        public AddressSuggestion $address,
        public PropertyType $type,
        public ?int $bedrooms = null,
        public ?int $bathrooms = null,
        public ?int $carSpaces = null,
    ) {}

    public function cacheKey(): string
    {
        return hash('sha256', implode('|', [
            mb_strtolower($this->address->label),
            $this->type->value,
            $this->bedrooms ?? '-',
            $this->bathrooms ?? '-',
            $this->carSpaces ?? '-',
        ]));
    }
}
