<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Valuation\PropertyType;

/**
 * How many real buyers are looking for a home like this one: confirmed, active alerts for the
 * suburb or a suburb within 5 km, the property type, enough bedrooms and a price range that
 * includes the expected price. Counts below the threshold are not shown as a number, so a
 * thin market is not overstated and no individual buyer can be singled out.
 *
 * Simple rules for Sprint 1; Sprint 9 replaces them with scored matching.
 */
class MatchedBuyerCounter
{
    public const THRESHOLD = 3;

    public const RADIUS_KM = 5.0;

    public function __construct(private readonly NearbySuburbs $nearby) {}

    public function count(Suburb $suburb, PropertyType $type, ?int $bedrooms, ?int $price): int
    {
        $suburbIds = $this->nearby->ids($suburb, self::RADIUS_KM);

        return BuyerSearch::query()
            ->live()
            ->whereHas('suburbs', fn ($q) => $q->whereIn('suburbs.id', $suburbIds))
            ->get(['id', 'user_id', 'property_types', 'min_price', 'max_price', 'min_bedrooms'])
            ->filter(fn (BuyerSearch $s): bool => $this->matches($s, $type, $bedrooms, $price))
            ->unique('user_id')
            ->count();
    }

    /**
     * @return array{count: int|null, threshold: int}
     */
    public function forDisplay(Suburb $suburb, PropertyType $type, ?int $bedrooms, ?int $price): array
    {
        $count = $this->count($suburb, $type, $bedrooms, $price);

        return ['count' => $count >= self::THRESHOLD ? $count : null, 'threshold' => self::THRESHOLD];
    }

    private function matches(BuyerSearch $search, PropertyType $type, ?int $bedrooms, ?int $price): bool
    {
        if ($search->property_types !== [] && ! in_array($type->value, $search->property_types, true)) {
            return false;
        }

        if ($search->min_bedrooms !== null && $bedrooms !== null && $bedrooms < $search->min_bedrooms) {
            return false;
        }

        if ($price !== null) {
            if ($search->min_price !== null && $price < $search->min_price) {
                return false;
            }
            if ($search->max_price !== null && $price > $search->max_price) {
                return false;
            }
        }

        return true;
    }
}
