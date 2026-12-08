<?php

namespace App\Domain\Valuation;

use Carbon\CarbonImmutable;

/**
 * A price range from one provider, in whole dollars.
 */
final readonly class EstimateResult
{
    public function __construct(
        public int $low,
        public int $mid,
        public int $high,
        public Confidence $confidence,
        public string $provider,
        public string $sourceLabel,
        public ?CarbonImmutable $sourceDate = null,
        public bool $isSuburbMedian = false,
    ) {}
}
