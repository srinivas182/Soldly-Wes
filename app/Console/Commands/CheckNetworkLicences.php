<?php

namespace App\Console\Commands;

use App\Domain\Network\NetworkMembers;
use Illuminate\Console\Command;

/** Network agents' licences (Sprint 18.1): reminders before they expire, and pausing once they have. */
class CheckNetworkLicences extends Command
{
    protected $signature = 'soldly:network:licences';

    protected $description = 'Remind network agents about expiring licences and pause expired ones';

    public function handle(NetworkMembers $members): int
    {
        $this->info('Paused for an expired licence: '.$members->remindLicences().'.');

        return self::SUCCESS;
    }
}
