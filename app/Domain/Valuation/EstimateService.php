<?php

namespace App\Domain\Valuation;

use App\Domain\Valuation\Models\PriceEstimate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Produces and stores an estimate: reuses a recent one for the same property (provider calls
 * cost money), otherwise asks each configured provider in order. When nobody has a figure, an
 * estimate without a price is stored so the page can say so honestly.
 */
class EstimateService
{
    /**
     * @param  list<PriceEstimator>  $estimators
     */
    public function __construct(private readonly array $estimators) {}

    public function estimate(PropertyQuery $query, ?int $storefrontId = null, ?int $userId = null): PriceEstimate
    {
        $cached = PriceEstimate::query()
            ->where('cache_key', $query->cacheKey())
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        $failed = false;
        $result = $cached === null ? $this->ask($query, $failed) : null;

        $estimate = new PriceEstimate([
            'storefront_id' => $storefrontId,
            'user_id' => $userId,
            'suburb_id' => $query->address->suburbId,
            'cache_key' => $query->cacheKey(),
            'address_label' => $query->address->label,
            'address_ref' => $query->address->ref,
            'street_address' => $query->address->streetAddress,
            'property_type' => $query->type,
            'bedrooms' => $query->bedrooms,
            'bathrooms' => $query->bathrooms,
            'car_spaces' => $query->carSpaces,
            'latitude' => $query->address->latitude,
            'longitude' => $query->address->longitude,
        ]);

        if ($cached !== null) {
            $estimate->fill($cached->only(['low', 'mid', 'high', 'confidence', 'is_suburb_median', 'provider', 'source_label', 'source_date', 'expires_at']));
        } else {
            $estimate->fill([
                'low' => $result?->low,
                'mid' => $result?->mid,
                'high' => $result?->high,
                'confidence' => $result?->confidence,
                'is_suburb_median' => $result !== null && $result->isSuburbMedian,
                'provider' => $result?->provider,
                'source_label' => $result?->sourceLabel,
                'source_date' => $result?->sourceDate,
                // After a provider outage the answer is only kept briefly, so the next visitor gets
                // the better estimate once the provider is back.
                'expires_at' => $failed ? now()->addHour() : now()->addDays((int) config('valuation.cache_days')),
            ]);
        }

        $estimate->save();

        return $estimate;
    }

    private function ask(PropertyQuery $query, bool &$failed): ?EstimateResult
    {
        foreach ($this->estimators as $estimator) {
            try {
                $result = $estimator->estimate($query);
                if ($result !== null) {
                    return $result;
                }
            } catch (Throwable $e) {
                $failed = true;
                Log::warning('Price estimate provider failed, trying the next one', ['provider' => $estimator->name(), 'error' => $e->getMessage()]);
            }
        }

        return null;
    }
}
