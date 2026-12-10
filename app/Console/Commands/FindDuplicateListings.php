<?php

namespace App\Console\Commands;

use App\Domain\Trust\DuplicateListings;
use Illuminate\Console\Command;

/** Sends possible duplicate listings to the trust team (Sprint 17.5). */
class FindDuplicateListings extends Command
{
    protected $signature = 'soldly:trust:duplicates';

    protected $description = 'Find the same home listed by different sellers or agencies';

    public function handle(DuplicateListings $duplicates): int
    {
        $this->info('New possible duplicates: '.$duplicates->scan().'.');

        return self::SUCCESS;
    }
}
