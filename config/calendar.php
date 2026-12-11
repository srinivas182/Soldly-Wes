<?php

/*
| Agents' own calendars (Sprint 14.4, decision 5): Google Calendar and Microsoft 365, both ways.
| Google needs its app verification for calendar access, Microsoft its publisher verification.
*/
return [
    'google' => [
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    ],
    'microsoft' => [
        'client_id' => env('MICROSOFT_CALENDAR_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CALENDAR_CLIENT_SECRET'),
        'tenant' => env('MICROSOFT_CALENDAR_TENANT', 'common'),
    ],
    // How far ahead SoldSolo's appointments are put in agents' calendars.
    'days_ahead' => 60,
];
