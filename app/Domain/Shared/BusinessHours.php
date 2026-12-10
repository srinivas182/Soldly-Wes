<?php

namespace App\Domain\Shared;

use Illuminate\Support\Carbon;

/** Business hours (8am to 6pm, Monday to Friday) in an Australian state's own time zone. */
final class BusinessHours
{
    public static function addMinutes(Carbon $from, int $minutes, string $state): Carbon
    {
        $tz = (string) config('sale.timezones.'.strtoupper($state), 'Australia/Sydney');
        $t = $from->copy()->setTimezone($tz);
        while ($minutes > 0) {
            if ($t->isWeekend() || $t->hour >= 18) {
                $t = $t->addDay()->setTime(8, 0);

                continue;
            }
            if ($t->hour < 8) {
                $t = $t->setTime(8, 0);
            }
            // At least a minute: within the last minute before 6pm (with seconds) the gap rounds to 0,
            // which used to loop forever (seen as CI hangs between 5:45 and 6pm Brisbane time).
            $step = min(max(1, (int) $t->diffInMinutes($t->copy()->setTime(18, 0))), $minutes);
            $t = $t->addMinutes($step);
            $minutes -= $step;
        }

        return $t->utc();
    }

    /** 9am on the business day that is this many business days after the given time. */
    public static function addDays(Carbon $from, int $days, string $state): Carbon
    {
        $tz = (string) config('sale.timezones.'.strtoupper($state), 'Australia/Sydney');
        $t = $from->copy()->setTimezone($tz);
        while ($days > 0) {
            $t = $t->addDay();
            if (! $t->isWeekend()) {
                $days--;
            }
        }

        return $t->setTime(9, 0)->utc();
    }

    /** NSW agency agreements: 5pm on the next day that is a business day or a Saturday. */
    public static function coolingOffEnd(Carbon $signed, string $state): Carbon
    {
        $tz = (string) config('sale.timezones.'.strtoupper($state), 'Australia/Sydney');
        $t = $signed->copy()->setTimezone($tz)->addDay();
        while ($t->isSunday()) {
            $t = $t->addDay();
        }

        return $t->setTime(17, 0)->utc();
    }
}
