<?php

namespace App\Console\Commands;

use App\Domain\Sale\Results\SaleReviews;
use Illuminate\Console\Command;

/** Asks sellers and buyers of settled sales for a verified review, and reminds once (Sprint 17.2). */
class AskForSaleReviews extends Command
{
    protected $signature = 'soldly:reviews:ask';

    protected $description = 'Ask for reviews of settled sales';

    public function handle(SaleReviews $reviews): int
    {
        $this->info('Review requests sent: '.$reviews->ask().'.');

        return self::SUCCESS;
    }
}
