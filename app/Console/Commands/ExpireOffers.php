<?php

namespace App\Console\Commands;

use App\Domain\Offer\OfferRoom;
use App\Domain\Offer\Offers;
use Illuminate\Console\Command;

/** Every 5 minutes: offers past the time they were open until expire, and both sides are told in the inbox. */
class ExpireOffers extends Command
{
    protected $signature = 'soldly:offers:expire';

    protected $description = 'Expire offers and close best-and-final rounds that are due';

    public function handle(Offers $offers, OfferRoom $room): int
    {
        $this->info('Expired '.$offers->expireDue().' offers.');
        $this->info('Closed '.$room->closeDueRounds().' best-and-final rounds.');

        return self::SUCCESS;
    }
}
