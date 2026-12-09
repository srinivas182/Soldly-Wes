<?php

namespace App\Console\Commands;

use App\Domain\Offer\Offers;
use Illuminate\Console\Command;

/** Every 15 minutes: offers past the time they were open until expire, and both sides are told in the inbox. */
class ExpireOffers extends Command
{
    protected $signature = 'soldly:offers:expire';

    protected $description = 'Expire offers past their open-until time';

    public function handle(Offers $offers): int
    {
        $this->info('Expired '.$offers->expireDue().' offers.');

        return self::SUCCESS;
    }
}
