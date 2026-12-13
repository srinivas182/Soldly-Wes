<?php

namespace App\Domain\Performance\Jobs;

use App\Domain\Performance\LeadBriefs;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Writes the AI lead brief in the background, so the enquiry or booking never waits on it (Sprint 33.7). */
class GenerateLeadBrief implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $type, public readonly int $id) {}

    public function handle(LeadBriefs $briefs): void
    {
        $briefs->generate($this->type, $this->id);
    }
}
