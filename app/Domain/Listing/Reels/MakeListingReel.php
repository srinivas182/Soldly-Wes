<?php

namespace App\Domain\Listing\Reels;

use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Makes or remakes one listing's reel in the background (Sprint 16.4). One at a time per listing. */
class MakeListingReel implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $listingId)
    {
        $this->runLong();
    }

    public function uniqueId(): string
    {
        return (string) $this->listingId;
    }

    public function handle(ListingReels $reels): void
    {
        $listing = Listing::acrossAgencies()->find($this->listingId);
        if ($listing !== null) {
            $reels->make($listing);
        }
    }
}
