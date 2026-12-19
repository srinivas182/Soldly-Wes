<?php

namespace App\Domain\Geo\Jobs;

use App\Domain\Geo\SuburbList;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** HQ's Refresh button on Admin, Platform, Suburbs (Sprint 29.9): one refresh at a time. */
class RefreshSuburbList implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong;

    public int $timeout = 600;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->runLong();
    }

    public function handle(SuburbList $list): void
    {
        try {
            $list->refresh();
        } catch (Throwable) {
            // The failure and its reason are saved for the admin page by SuburbList::refresh().
        }
    }
}
