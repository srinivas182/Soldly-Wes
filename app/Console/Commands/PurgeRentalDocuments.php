<?php

namespace App\Console\Commands;

use App\Domain\Rental\RentalApplications;
use Illuminate\Console\Command;

/** Deletes renters' application documents past their date (Sprint 17.3). */
class PurgeRentalDocuments extends Command
{
    protected $signature = 'soldly:rentals:purge';

    protected $description = 'Delete rental application documents 90 days after a decision';

    public function handle(RentalApplications $applications): int
    {
        $this->info('Documents deleted: '.$applications->purge().'.');

        return self::SUCCESS;
    }
}
