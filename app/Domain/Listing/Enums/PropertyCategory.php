<?php

namespace App\Domain\Listing\Enums;

/**
 * One listing model covers every category. Each maps to a REAXML element.
 */
enum PropertyCategory: string
{
    case Residential = 'residential';
    case Land = 'land';
    case Rural = 'rural';
    case Commercial = 'commercial';
    case Business = 'business';
    case HolidayRental = 'holiday_rental';

    public function label(): string
    {
        return match ($this) {
            self::Residential => 'Residential',
            self::Land => 'Land',
            self::Rural => 'Rural',
            self::Commercial => 'Commercial',
            self::Business => 'Business',
            self::HolidayRental => 'Holiday rental',
        };
    }

    /** The REAXML element used for this category and listing type. */
    public function reaxmlElement(ListingType $type): string
    {
        return match ($this) {
            self::Residential => $type === ListingType::Rental ? 'rental' : 'residential',
            self::Land => 'land',
            self::Rural => 'rural',
            self::Commercial => 'commercial',
            self::Business => 'business',
            self::HolidayRental => 'holidayRental',
        };
    }
}
