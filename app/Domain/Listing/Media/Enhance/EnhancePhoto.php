<?php

namespace App\Domain\Listing\Media\Enhance;

use App\Domain\Listing\Models\ListingMedia;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends a photo to Autoenhance, then checks back every 30 seconds until it is ready (Sprint 44.1). */
class EnhancePhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 60;

    public function __construct(public int $mediaId) {}

    public function handle(PhotoEnhancer $enhancer): void
    {
        $media = ListingMedia::query()->with('listing')->find($this->mediaId);
        if ($media === null) {
            return;
        }
        if ($media->enhance_status === 'queued') {
            $enhancer->submit($media);
        }
        if (! $enhancer->collect($media->refresh())) {
            self::dispatch($this->mediaId)->delay(now()->addSeconds(30));
        }
    }
}
