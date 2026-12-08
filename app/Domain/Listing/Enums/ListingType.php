<?php

namespace App\Domain\Listing\Enums;

enum ListingType: string
{
    case Sale = 'sale';
    case Rental = 'rental';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'For sale',
            self::Rental => 'For rent',
        };
    }
}
