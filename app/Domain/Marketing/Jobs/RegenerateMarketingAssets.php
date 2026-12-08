<?php

namespace App\Domain\Marketing\Jobs;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Templates\MarketingAssets;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Remakes a public listing's marketing pieces after a change. One job per listing at a time,
 * and it does nothing when nothing the pieces show has changed.
 */
class RegenerateMarketingAssets implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $listingId) {}

    public function uniqueId(): string
    {
        return (string) $this->listingId;
    }

    public function handle(MarketingAssets $assets): void
    {
        $listing = Listing::acrossAgencies()->find($this->listingId);
        if ($listing !== null && in_array($listing->status, PublicListings::VISIBLE, true)) {
            $assets->generate($listing);
        }
    }
}
