<?php

namespace App\Domain\Agent\Calendar;

use InvalidArgumentException;

/** Google and Microsoft calendars (Sprint 14.4). Tests swap in fakes. */
class CalendarProviders
{
    public const KEYS = ['google', 'microsoft'];

    /** @var array<string, CalendarProvider> */
    private array $fakes = [];

    public function for(string $key): CalendarProvider
    {
        return $this->fakes[$key] ?? match ($key) {
            'google' => app(GoogleCalendar::class),
            'microsoft' => app(MicrosoftCalendar::class),
            default => throw new InvalidArgumentException("Unknown calendar {$key}."),
        };
    }

    public function fake(string $key, CalendarProvider $provider): void
    {
        $this->fakes[$key] = $provider;
    }
}
