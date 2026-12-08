<?php

namespace App\Console\Commands;

use App\Domain\Listing\Review\ListingApprovals;
use Illuminate\Console\Command;

/** Reminds approvers once about listings waiting longer than one business day. */
class RemindOverdueReviews extends Command
{
    protected $signature = 'soldly:reviews:remind';

    protected $description = 'Remind approvers about overdue listing reviews';

    public function handle(ListingApprovals $approvals): int
    {
        $this->info('Reminded approvers about '.$approvals->remindOverdue().' listings.');

        return self::SUCCESS;
    }
}
