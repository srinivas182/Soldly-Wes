<?php

namespace App\Domain\Plans;

use Illuminate\Support\Carbon;

/**
 * When automated texts may go (Sprint 33.4): the telemarketing calling hours in the person's own
 * time zone, weekdays 9am to 8pm and Saturday 9am to 5pm, none on Sundays or public holidays.
 */
class SendingHours
{
    /** The first time at or after $at that a text may go, in the state's time zone. */
    public static function next(Carbon $at, string $tz, ?string $state): Carbon
    {
        $t = $at->copy()->setTimezone($tz);
        for ($i = 0; $i < 14; $i++) {
            $open = $t->copy()->setTime(9, 0);
            $close = $t->copy()->setTime($t->isSaturday() ? 17 : 20, 0);
            if (! $t->isSunday() && ! self::holiday($t, $state)) {
                if ($t->lt($open)) {
                    return $open->utc();
                }
                if ($t->lt($close)) {
                    return $t->utc();
                }
            }
            $t = $t->addDay()->setTime(9, 0);
        }

        return $t->utc();
    }

    public static function holiday(Carbon $day, ?string $state): bool
    {
        $holidays = (array) config('sale.holidays', []);
        $date = $day->toDateString();

        return in_array($date, (array) ($holidays['ALL'] ?? []), true) || ($state !== null && in_array($date, (array) ($holidays[strtoupper($state)] ?? []), true));
    }
}
