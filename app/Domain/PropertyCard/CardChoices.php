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

    public const FLOORS = ['Polished tile', 'Matte tile', 'Timber', 'Engineered timber', 'Carpet', 'Vinyl plank', 'Laminate', 'Polished concrete'];

    public const WALLS = ['Painted plaster', 'Plaster', 'Full height tile', 'Half height tile', 'Feature panel', 'Exposed brick'];

    public const CEILINGS = ['Painted plaster', 'Plaster', 'Timber', 'Decorative', 'Exposed beams'];

    public const BENCHES = ['Engineered stone', 'Natural stone', 'Laminate', 'Timber', 'Stainless steel', 'Concrete'];

    public const WINDOWS = ['Aluminium', 'Timber', 'uPVC'];

    public const WINDOW_COVERS = ['Curtains and sheers', 'Curtains', 'Sheers', 'Roller blinds', 'Venetians', 'Plantation shutters', 'None'];

    public const HEATING = ['Reverse cycle', 'Ducted heating', 'Split system', 'Evaporative cooling', 'Ceiling fan', 'Underfloor heating', 'None'];

    /** Rooms that have a benchtop. */
    public const WITH_BENCH = ['Kitchen', "Butler's pantry", 'Bathroom', 'Ensuite', 'Powder room', 'Laundry'];

    /** Own lines of a room: a name and a value, 20 at most (SRE takes the same). */
    public const MAX_EXTRAS = 20;

    /** Photos in one room. */
    public const MAX_ROOM_PHOTOS = 20;

    public const POWER_SOURCES = ['Electric', 'Gas', 'Induction', 'Dual fuel'];

    public const HOT_WATER = ['Gas instantaneous', 'Gas storage', 'Electric storage', 'Electric heat pump', 'Solar', 'Solar with gas boost', 'Solar with electric boost'];

    /** What powers the home (Sprint 72.3). */
    public const HOME_POWER = ['Solar panels', 'Home battery', 'Mains gas', 'Bottled gas', 'Car charger'];

    public const PLANS = ['keep' => 'Keep it', 'sell' => 'Sell it', 'lease' => 'Lease it'];

    /** Appliances people often have, offered as you type; any name is fine. */
    public const THINGS = ['Oven', 'Cooktop', 'Rangehood', 'Dishwasher', 'Fridge', 'Microwave', 'Washing machine', 'Dryer', 'Air conditioner',
        'Hot water system', 'Heater', 'Ceiling fan', 'TV', 'Pool pump', 'Garage door motor', 'Alarm system', 'Solar inverter'];

    /** Features only offices and shops need: shown only for a commercial place. */
    public const COMMERCIAL_FEATURES = ['boardroom' => 'Boardroom', 'cbd_access' => 'CBD access', 'fit_out_funding' => 'Fit-out funding',
        'freeway_access' => 'Freeway access', 'lease_incentives' => 'Lease incentives', 'loading_dock' => 'Loading docks',
        'outdoor_space' => 'Outdoor space', 'shower_facilities' => 'Shower facilities', 'signage_options' => 'Signage options'];

    /** Appliances on one card. */
    public const MAX_THINGS = 200;

    /**
     * The features a card offers, grouped as the listing groups them; commercial ones only for a commercial place.
     *
     * @return array<string, array<string, string>>
     */
    public static function features(string $category): array
    {
        $groups = [];
        foreach ((array) config('listing.features') as $group => $items) {
            $items = array_diff_key((array) $items, self::COMMERCIAL_FEATURES);
            if ($items !== [] && $group !== 'nearby') {
                $groups[(string) $group] = $items;
            }
        }
        if ($category === 'commercial') {
            $groups['commercial'] = self::COMMERCIAL_FEATURES;
        }

        return $groups;
    }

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
