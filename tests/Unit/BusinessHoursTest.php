<?php

namespace Tests\Unit;

use App\Domain\Shared\BusinessHours;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Business-hours sums (8am to 6pm, weekdays) used for reply deadlines. */
class BusinessHoursTest extends TestCase
{
    public function test_minutes_carry_over_to_the_next_business_day(): void
    {
        $due = BusinessHours::addMinutes(Carbon::parse('2026-12-14 17:50:00', 'Australia/Brisbane'), 15, 'QLD');
        $this->assertSame('2026-12-15 08:05', $due->setTimezone('Australia/Brisbane')->format('Y-m-d H:i'));
    }

    public function test_seconds_just_before_six_never_stall(): void
    {
        // Used to loop forever: the last part-minute before 6pm rounded down to a zero-minute step.
        $due = BusinessHours::addMinutes(Carbon::parse('2026-12-14 17:50:30', 'Australia/Brisbane'), 15, 'QLD');
        $this->assertSame('2026-12-15 08:05', $due->setTimezone('Australia/Brisbane')->format('Y-m-d H:i'));

        $due = BusinessHours::addMinutes(Carbon::parse('2026-12-18 17:59:59', 'Australia/Sydney'), 30, 'NSW'); // a Friday
        $this->assertSame('2026-12-21 08:29', $due->setTimezone('Australia/Sydney')->format('Y-m-d H:i'));
    }
}
