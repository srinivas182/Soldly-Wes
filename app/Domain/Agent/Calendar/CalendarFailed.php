<?php

namespace App\Domain\Agent\Calendar;

use RuntimeException;

/** A calendar call failed; `reconnect` means the agent must connect the calendar again. */
class CalendarFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $reconnect = false)
    {
        parent::__construct($message);
    }
}
