<?php

namespace App\Console\Commands;

use App\Domain\Sale\SaleReminders;
use Illuminate\Console\Command;

/** Emails the seller or agent and both conveyancers two days before each step to settlement is due. */
class RemindSaleSteps extends Command
{
    protected $signature = 'soldly:sales:remind';

    protected $description = 'Remind everyone on a sale about steps due in the next two days';

    public function handle(SaleReminders $reminders): int
    {
        $this->info($reminders->send().' steps reminded.');

        return self::SUCCESS;
    }
}
