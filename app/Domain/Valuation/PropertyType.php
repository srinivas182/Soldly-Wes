<?php

namespace App\Domain\Valuation;

enum PropertyType: string
{
    case House = 'house';
    case Unit = 'unit';
    case Townhouse = 'townhouse';
    case Land = 'land';

    public function label(): string
    {
        return match ($this) {
            self::House => 'House',
            self::Unit => 'Apartment or unit',
            self::Townhouse => 'Townhouse',
            self::Land => 'Land',
        };
    }

    /** Suburb medians are published for houses and units; townhouses use the unit median. */
    public function medianType(): self
    {
        return match ($this) {
            self::Townhouse => self::Unit,
            default => $this,
        };
    }
}
