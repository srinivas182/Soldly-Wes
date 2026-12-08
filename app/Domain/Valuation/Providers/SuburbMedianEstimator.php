<?php

namespace App\Domain\Valuation\Providers;

use App\Domain\Valuation\Confidence;
use App\Domain\Valuation\EstimateResult;
use App\Domain\Valuation\Models\SuburbMedian;
use App\Domain\Valuation\PriceEstimator;
use App\Domain\Valuation\PropertyQuery;
use App\Domain\Valuation\PropertyType;
use Carbon\CarbonImmutable;

/**
 * Fallback from published suburb medians. It is a suburb figure, not an estimate for the
 * property, so it is always low confidence and labelled as a suburb median.
 */
class SuburbMedianEstimator implements PriceEstimator
{
    public function estimate(PropertyQuery $query): ?EstimateResult
    {
        $suburbId = $query->address->suburbId;

        if ($suburbId === null || $query->type === PropertyType::Land) {
            return null;
        }

        $median = SuburbMedian::query()
            ->where('suburb_id', $suburbId)
            ->where('property_type', $query->type->medianType()->value)
            ->where('period_end', '>=', now()->subMonths((int) config('valuation.median_max_age_months'))->toDateString())
            ->latest('period_end')
            ->first();

        if ($median === null) {
            return null;
        }

        $spread = (float) config('valuation.median_spread');
        $mid = $median->median_price;

        return new EstimateResult(
            low: $this->round($mid * (1 - $spread)),
            mid: $this->round($mid),
            high: $this->round($mid * (1 + $spread)),
            confidence: Confidence::Low,
            provider: $this->name(),
            sourceLabel: "Suburb median for {$query->type->medianType()->label()}s, {$median->source}",
            sourceDate: CarbonImmutable::parse($median->period_end),
            isSuburbMedian: true,
        );
    }

    public function name(): string
    {
        return 'suburb_median';
    }

    private function round(float|int $value): int
    {
        return (int) (round($value / 5000) * 5000);
    }
}
