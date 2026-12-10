<?php

namespace App\Console\Commands;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Reels\ListingReels;
use App\Domain\Listing\Reels\MakeListingReel;
use Illuminate\Console\Command;

/** Queues a reel for every live listing whose photos, price or words changed since its last reel (Sprint 16.4). */
class MakeListingReels extends Command
{
    protected $signature = 'soldly:reels';

    protected $description = 'Make or remake listing reels that are due';

    public function handle(ListingReels $reels): int
    {
        if (! $reels->available()) {
            $this->warn('ffmpeg is not available, so no reels were made.');

            return self::SUCCESS;
        }
        $queued = 0;
        Listing::acrossAgencies()->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])
            ->whereHas('photos')->each(function (Listing $listing) use ($reels, &$queued): void {
                if ($reels->due($listing)) {
                    MakeListingReel::dispatch($listing->id);
                    $queued++;
                }
            });
        $this->info("Reels queued: {$queued}.");

        return self::SUCCESS;
    }
}
