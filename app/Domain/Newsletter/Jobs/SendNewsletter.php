<?php

namespace App\Domain\Newsletter\Jobs;

use App\Domain\Newsletter\Newsletter;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Shared\Queue\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one newsletter in the background (Sprint 33.5). Safe to run again: nobody gets it twice. */
class SendNewsletter implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong;

    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public readonly int $newsletterId)
    {
        $this->runLong();
    }

    public function uniqueId(): string
    {
        return (string) $this->newsletterId;
    }

    public function handle(Newsletters $newsletters): void
    {
        $newsletter = Newsletter::query()->find($this->newsletterId);
        if ($newsletter !== null) {
            $newsletters->deliver($newsletter);
        }
    }
}
