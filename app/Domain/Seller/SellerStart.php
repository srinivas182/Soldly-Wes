<?php

namespace App\Domain\Seller;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\PropertyCategory;
use App\Domain\Listing\Models\Listing;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Domain\Valuation\PropertyType;
use App\Models\User;

/**
 * Turns a new seller's estimate into their draft listing, linked to the storefront (and its
 * agency, if any) they signed up on. Runs once per estimate.
 */
class SellerStart
{
    public function begin(User $user, ?PriceEstimate $estimate, ?Storefront $storefront): ?Listing
    {
        if ($storefront !== null && $user->storefront_id === null) {
            $user->forceFill(['storefront_id' => $storefront->id])->save();
        }

        if ($estimate === null || $estimate->suburb === null) {
            return null;
        }

        $existing = Listing::acrossAgencies()->where('seller_id', $user->id)->where('price_estimate_id', $estimate->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        [$unit, $number, $street] = $this->splitStreet($estimate->street_address);
        $type = $estimate->property_type;

        $listing = new Listing([
            'agency_id' => $storefront?->agency_id,
            'seller_id' => $user->id,
            'listing_type' => ListingType::Sale,
            'category' => $type === PropertyType::Land ? PropertyCategory::Land : PropertyCategory::Residential,
            'property_type' => $type === PropertyType::Land ? 'residential_land' : $type->value,
            'unit_number' => $unit,
            'street_number' => $number,
            'street_name' => $street,
            'suburb_id' => $estimate->suburb_id,
            'suburb_name' => $estimate->suburb->name,
            'state' => $estimate->suburb->state,
            'postcode' => $estimate->suburb->postcode,
            'latitude' => $estimate->latitude,
            'longitude' => $estimate->longitude,
            'bedrooms' => $estimate->bedrooms,
            'bathrooms' => $estimate->bathrooms,
            'car_spaces' => $estimate->car_spaces,
            'source' => 'soldly',
        ]);
        $listing->forceFill(['price_estimate_id' => $estimate->id])->save();

        $estimate->forceFill(['user_id' => $user->id])->save();

        return $listing;
    }

    /**
     * "Unit 2, 10 Bay Street" into ["2", "10", "Bay Street"]; "7 Elm Court" into [null, "7", "Elm Court"].
     *
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    public function splitStreet(?string $street): array
    {
        if ($street === null || trim($street) === '') {
            return [null, null, null];
        }

        $unit = null;
        $rest = trim($street);

        if (preg_match('/^(?:unit|apartment|apt|flat|shop|suite|villa)\s+([\w-]+)\s*,\s*(.+)$/i', $rest, $m) === 1) {
            [$unit, $rest] = [$m[1], $m[2]];
        } elseif (preg_match('/^([\w-]+)\s*\/\s*(.+)$/', $rest, $m) === 1) {
            [$unit, $rest] = [$m[1], $m[2]];
        }

        if (preg_match('/^(\d+[A-Za-z]?(?:-\d+[A-Za-z]?)?)\s+(.+)$/', $rest, $m) === 1) {
            return [$unit, $m[1], $m[2]];
        }

        return [$unit, null, $rest];
    }
}
