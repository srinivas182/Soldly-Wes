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
            $step = min((int) $t->diffInMinutes($t->copy()->setTime(18, 0)), $minutes);
            $t = $t->addMinutes($step);
            $minutes -= $step;
        }

        return $t->utc();
    }
}
