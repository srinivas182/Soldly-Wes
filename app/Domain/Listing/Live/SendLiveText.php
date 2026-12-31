<?php

namespace App\Domain\Listing\Live;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Texts the seller that their listing is live, after quiet hours if it was approved at night (Sprint 71.4). */
class SendLiveText implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $listingId) {}

    public function handle(LiveNotice $notice): void
    {
        $listing = Listing::acrossAgencies()->find($this->listingId);
        if ($listing !== null && $listing->status === ListingStatus::Active) {
            $notice->text($listing);
        }
    }
}
