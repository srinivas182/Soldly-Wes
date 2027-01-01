<?php

namespace App\Domain\PropertyCard;

/**
 * The fixed choices of a Property Card (Sprint 72, from Srini's pack of 1 January 2027). Every surface also takes
 * the owner's own words.
 */
final class CardChoices
{
    /** Homes: the types SRE takes too (Sprint 72.9 sends only these). */
    public const HOME_TYPES = [
        'house' => 'House', 'unit' => 'Unit', 'apartment' => 'Apartment', 'townhouse' => 'Townhouse', 'villa' => 'Villa',
        'duplex' => 'Duplex', 'terrace' => 'Terrace', 'studio' => 'Studio', 'flat' => 'Flat', 'acreage' => 'Acreage',
        'block_of_units' => 'Block of units', 'retirement' => 'Retirement', 'serviced_apartment' => 'Serviced apartment',
        'warehouse_conversion' => 'Warehouse conversion', 'other' => 'Other',
    ];

    /** Commercial places: the types SRE takes (Srini, 1 Jan 2027, correction 4 changed). */
    public const COMMERCIAL_TYPES = [
        'office' => 'Offices', 'retail' => 'Retail', 'industrial' => 'Industrial / Warehouse', 'showroom' => 'Showrooms / Bulky goods',
        'hospitality' => 'Hotel / Leisure', 'medical' => 'Medical / Consulting',
    ];

    public const ROOMS = ['Entrance', 'Living', 'Dining', 'Kitchen', "Butler's pantry", 'Primary bedroom', 'Bedroom', 'Ensuite',
        'Bathroom', 'Powder room', 'Laundry', 'Study', 'Theatre', 'Rumpus', 'Hallway', 'Stairwell', 'Walk-in robe', 'Garage',
        'Alfresco', 'Balcony', 'Deck'];

    public const COMMERCIAL_ROOMS = ['Office', 'Boardroom', 'Storage'];

    /** A listing's property type, as a card type. */
    public const FROM_LISTING = [
        'house' => 'house', 'unit' => 'unit', 'apartment' => 'apartment', 'townhouse' => 'townhouse', 'villa' => 'villa',
        'duplex_semi_detached' => 'duplex', 'terrace' => 'terrace', 'studio' => 'studio', 'flat' => 'flat',
        'acreage_semi_rural' => 'acreage', 'block_of_units' => 'block_of_units', 'retirement' => 'retirement',
        'serviced_apartment' => 'serviced_apartment', 'retail' => 'retail', 'office' => 'office',
        'industrial_warehouse' => 'industrial', 'showroom' => 'showroom', 'medical_consulting' => 'medical',
        'hotel_leisure' => 'hospitality',
    ];

    /** @return list<string> */
    public static function rooms(string $category): array
    {
        return $category === 'commercial' ? [...self::ROOMS, ...self::COMMERCIAL_ROOMS] : self::ROOMS;
    }

    /** @return array<string, string> */
    public static function types(string $category): array
    {
        return $category === 'commercial' ? self::COMMERCIAL_TYPES : self::HOME_TYPES;
    }

    public static function typeLabel(string $category, string $type): string
    {
        return self::types($category)[$type] ?? 'Other';
    }
}
