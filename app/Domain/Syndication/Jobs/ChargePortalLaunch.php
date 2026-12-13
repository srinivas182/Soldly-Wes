<?php

namespace App\Domain\Syndication\Jobs;

use App\Domain\Syndication\Launches\PortalLaunches;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Records a listing's launch through Soldly's portal accounts and bills it (Sprint 31.1). */
class ChargePortalLaunch implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $listingId, public readonly ?int $portalId = null) {}

    public function uniqueId(): string
    {
        return (string) $this->listingId;
    }

    public function handle(PortalLaunches $launches): void
    {
        $launches->wentLive($this->listingId, $this->portalId);
    }
}
