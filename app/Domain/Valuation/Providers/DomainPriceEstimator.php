<?php

namespace App\Domain\Valuation\Providers;

use App\Domain\Valuation\Confidence;
use App\Domain\Valuation\EstimateResult;
use App\Domain\Valuation\PriceEstimator;
use App\Domain\Valuation\PropertyQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Domain's price estimate (Properties API: _suggest to find the property, then priceEstimate).
 * Needs a Domain developer client with the api_properties_read scope. Response handling follows
 * Domain's published examples; confirm it during sandbox sign-off.
 */
class DomainPriceEstimator implements PriceEstimator
{
    public function configured(): bool
    {
        return filled(config('valuation.domain.client_id')) && filled(config('valuation.domain.client_secret'));
    }

    public function estimate(PropertyQuery $query): ?EstimateResult
    {
        if (! $this->configured() || ! $query->address->isStreetAddress()) {
            return null;
        }

        $propertyId = $this->findProperty($query);
        if ($propertyId === null) {
            return null;
        }

        $response = $this->api()->get('/v1/properties/'.rawurlencode($propertyId).'/priceEstimate');
        if ($response->status() === 404) {
            return null;
        }
        $response->throw();

        $low = $response->json('lowerPrice');
        $mid = $response->json('midPrice');
        $high = $response->json('upperPrice');
        if (! is_numeric($low) || ! is_numeric($mid) || ! is_numeric($high) || (int) $mid <= 0) {
            return null;
        }

        $divisor = max(1, (int) config('valuation.domain.price_divisor'));
        $date = $response->json('date');

        return new EstimateResult(
            low: (int) round(((int) $low) / $divisor),
            mid: (int) round(((int) $mid) / $divisor),
            high: (int) round(((int) $high) / $divisor),
            confidence: $this->confidence($response->json('priceConfidence')),
            provider: $this->name(),
            sourceLabel: 'Domain price estimate',
            sourceDate: is_string($date) ? CarbonImmutable::parse($date) : null,
        );
    }

    public function name(): string
    {
        return 'domain';
    }

    private function findProperty(PropertyQuery $query): ?string
    {
        $response = $this->api()->get('/v1/properties/_suggest', [
            'terms' => $query->address->label,
            'pageSize' => 1,
            'channel' => 'All',
        ]);
        $response->throw();

        $first = $response->json('0.id');

        return is_string($first) && $first !== '' ? $first : null;
    }

    private function confidence(mixed $value): Confidence
    {
        return match (is_string($value) ? strtolower($value) : '') {
            'high', 'recentlysold' => Confidence::High,
            'medium' => Confidence::Medium,
            default => Confidence::Low,
        };
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('valuation.domain.base_url'), '/'))
            ->acceptJson()
            ->timeout(8)
            ->withToken($this->token());
    }

    private function token(): string
    {
        /** @var string */
        return Cache::remember('valuation.domain.token', now()->addMinutes(50), function (): string {
            $response = Http::asForm()->timeout(8)->post((string) config('valuation.domain.token_url'), [
                'grant_type' => 'client_credentials',
                'client_id' => config('valuation.domain.client_id'),
                'client_secret' => config('valuation.domain.client_secret'),
                'scope' => config('valuation.domain.scopes'),
            ]);
            $response->throw();

            return (string) $response->json('access_token');
        });
    }
}
