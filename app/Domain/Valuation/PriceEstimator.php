<?php

namespace App\Domain\Valuation;

/**
 * A source of price estimates. Returns null when it has no estimate for the property; throws
 * only on technical failure (the service then tries the next provider).
 */
interface PriceEstimator
{
    public function estimate(PropertyQuery $query): ?EstimateResult;

    public function name(): string;
}
