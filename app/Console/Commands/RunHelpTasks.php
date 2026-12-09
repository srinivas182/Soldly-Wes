<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\HelpBookings;
use Illuminate\Console\Command;

/** Get Help: hand on missed offers, send agreements after the guide wait, confirm jobs done 48 hours ago. */
class RunHelpTasks extends Command
{
    protected $signature = 'soldly:help:run';

    protected $description = 'Move Get Help tasks along: missed offers, due agreements, automatic confirmation';

    public function handle(HelpBookings $bookings): int
    {
        $r = $bookings->tick();
        $this->info("{$r['missed']} offers missed, {$r['agreements']} agreements sent, {$r['confirmed']} jobs confirmed.");

        return self::SUCCESS;
    }
}
