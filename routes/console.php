<?php

use Illuminate\Support\Facades\Schedule;

// Outbox: safety sweep every minute (most events are delivered right after commit),
// and daily clean-up of fully delivered events past the retention window.
Schedule::command('soldly:outbox:dispatch')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('soldly:outbox:prune')->dailyAt('03:15')->onOneServer();
