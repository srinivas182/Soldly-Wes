<?php

namespace App\Console\Commands;

use App\Domain\Seller\HqFollowUp;
use Illuminate\Console\Command;

/** Sprint 69.7: tell private sellers about buyers who have waited a day for a reply. Once per enquiry. */
class RemindSellersOfBuyers extends Command
{
    protected $signature = 'soldly:sellers:buyers-waiting';

    protected $description = 'Remind private sellers about buyer enquiries left unanswered for a day';

    public function handle(HqFollowUp $followUp): int
    {
        $this->info('Reminded '.$followUp->remindSellers().' sellers.');

        return self::SUCCESS;
    }
}
