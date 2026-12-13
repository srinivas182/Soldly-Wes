<?php

namespace App\Domain\Ads\Jobs;

use App\Domain\Ads\AdCampaign;
use App\Domain\Ads\Ads;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Starts an approved ad on its platforms, in the background (Sprint 33.8). */
class LaunchAd implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $adId) {}

    public function uniqueId(): string
    {
        return (string) $this->adId;
    }

    public function handle(Ads $ads): void
    {
        $ad = AdCampaign::query()->find($this->adId);
        if ($ad !== null && $ad->status === 'live') {
            $ads->launch($ad);
        }
    }
}
