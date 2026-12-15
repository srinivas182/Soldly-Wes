<?php

namespace App\Console\Commands;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Leads\BuyerScores;
use Illuminate\Console\Command;

/** Keeps likelihood scores current (Sprint 47.3): quiet buyers drift down, and new signals count. */
class ScoreBuyerLeads extends Command
{
    protected $signature = 'soldly:leads:score';

    protected $description = 'Rescore buyer leads from the last 120 days';

    public function handle(BuyerScores $scores): int
    {
        $n = 0;
        Enquiry::acrossAgencies()->whereNotNull('listing_id')->where('received_at', '>=', now()->subDays(120))->orderBy('id')
            ->chunkById(500, function ($chunk) use ($scores, &$n) {
                foreach ($chunk as $enquiry) {
                    $scores->rescore($enquiry);
                    $n++;
                }
            });
        $this->info("Scored {$n} buyer leads.");

        return self::SUCCESS;
    }
}
