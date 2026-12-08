<?php

namespace App\Domain\Listing\Jobs;

use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Models\ListingMedia;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Coaches one new photo in the background, so uploads stay quick.
 */
class CoachPhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $mediaId) {}

    public function handle(PhotoCoach $coach): void
    {
        $photo = ListingMedia::query()->find($this->mediaId);
        if ($photo !== null) {
            $coach->coach($photo);
        }
    }
}
