<?php

namespace App\Domain\Storefront;

use App\Domain\Storefront\Models\Storefront;

/**
 * The storefront the current request was made to, or none for the platform domain
 * (SoldSolo for agencies, back offices and the API).
 */
class CurrentStorefront
{
    private ?Storefront $storefront = null;

    public function set(?Storefront $storefront): void
    {
        $this->storefront = $storefront;
    }

    public function get(): ?Storefront
    {
        return $this->storefront;
    }

    public function has(): bool
    {
        return $this->storefront !== null;
    }

    public function id(): ?int
    {
        return $this->storefront?->id;
    }
}
