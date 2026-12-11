<?php

namespace App\Console\Commands;

use App\Domain\Agent\Calendar\CalendarSync;
use App\Domain\Agent\Models\CalendarConnection;
use Illuminate\Console\Command;

/** Every 5 minutes (Sprint 14.4): agents' calendars in, SoldSolo's appointments out. */
class SyncCalendars extends Command
{
    protected $signature = 'soldly:calendar:sync';

    protected $description = 'Sync agents’ Google and Microsoft calendars';

    public function handle(CalendarSync $sync): int
    {
        $count = 0;
        foreach (CalendarConnection::query()->whereIn('status', ['active', 'failing'])->get() as $c) {
            $sync->sync($c);
            $count++;
        }
        $this->info("Synced {$count} calendars.");

        return self::SUCCESS;
    }
}
