<?php

/*
 * The Academy (Sprints 41–42). HeyGen keys are set in Admin › Integrations (stored encrypted), or here from the
 * server's .env. Never paste keys into chat or email.
 */
return [
    'heygen' => [
        'key' => env('HEYGEN_API_KEY', ''),
        'base' => env('HEYGEN_BASE', 'https://api.heygen.com'),
        // Shown to HQ before making videos: US dollars per minute of video (HeyGen API, standard avatars).
        'cost_per_minute' => (float) env('HEYGEN_COST_PER_MINUTE', 1.0),
    ],
];
