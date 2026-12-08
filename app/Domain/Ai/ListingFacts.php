<?php

namespace App\Domain\Ai;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Studio\ListingSchema;

/**
 * The confirmed facts the AI may write from. Nothing about the seller (name, email, phone) is
 * ever included, and the street number only when the seller shows the address.
 */
class ListingFacts
{
    /**
     * @return array<string, mixed>
     */
    public function for(Listing $listing): array
    {
        $types = array_merge(...array_values(ListingSchema::TYPES));
        $featureLabels = array_merge(...array_values((array) config('listing.features')));
        $rental = $listing->listing_type === ListingType::Rental;

        $facts = [
            'listing' => $rental ? 'for rent' : 'for sale',
            'property type' => $types[$listing->property_type] ?? $listing->property_type,
            'street' => $listing->display_street_address ? trim("{$listing->street_number} {$listing->street_name}") : $listing->street_name,
            'suburb' => $listing->suburb_name,
            'state' => $listing->state,
            'postcode' => $listing->postcode,
            'bedrooms' => $listing->bedrooms,
            'bathrooms' => $listing->bathrooms,
            'ensuites' => $listing->ensuites,
            'toilets' => $listing->toilets,
            'car spaces' => $listing->car_spaces,
            'garages' => $listing->garages,
            'carports' => $listing->carports,
            'land size' => $listing->land_area !== null ? rtrim(rtrim((string) $listing->land_area, '0'), '.').' '.($listing->land_area_unit === 'ha' ? 'hectares' : ($listing->land_area_unit === 'acre' ? 'acres' : 'square metres')) : null,
            'floor area' => $listing->building_area !== null ? rtrim(rtrim((string) $listing->building_area, '0'), '.').' square metres' : null,
            'year built' => $listing->year_built,
            'energy rating' => $listing->energy_rating !== null ? $listing->energy_rating.' stars' : null,
            'zoning' => $listing->zoning,
            'features' => array_values(array_filter(array_map(fn (string $f) => $featureLabels[$f] ?? null, $listing->features ?? []))),
            'details seen in photos and confirmed by the seller' => $listing->highlights ?? [],
            'lease' => $listing->lease_details,
            'business' => $listing->business_details,
            'sale method' => $rental ? null : $listing->sale_method?->label(),
            'auction date' => $listing->auction_at?->timezone('Australia/Sydney')->format('l j F Y, g:ia'),
            'price shown to buyers' => $rental ? null : ($listing->show_price ? $listing->price_display : null),
            'rent per week' => $rental && $listing->rent_per_week !== null ? '$'.number_format($listing->rent_per_week) : null,
            'available from' => $listing->available_from?->format('j F Y'),
        ];

        return array_filter($facts, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
