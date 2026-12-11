<?php

/*
| Hand-off of approved tenancies to property management software (Sprint 17.4). PropertyMe and
| Console Cloud give API access to integration partners only, so each shows as "available soon"
| until SoldSolo's partner credentials are set here. The payload is the same for both; each
| connector maps it to the provider's API.
*/

return [
    'providers' => [
        'propertyme' => [
            'name' => 'PropertyMe',
            'base_url' => env('PROPERTYME_API_URL', 'https://app.propertyme.com/api'),
            'client_id' => env('PROPERTYME_CLIENT_ID'),
            'client_secret' => env('PROPERTYME_CLIENT_SECRET'),
        ],
        'console' => [
            'name' => 'Console Cloud',
            'base_url' => env('CONSOLE_CLOUD_API_URL'),
            'client_id' => env('CONSOLE_CLOUD_CLIENT_ID'),
            'client_secret' => env('CONSOLE_CLOUD_CLIENT_SECRET'),
        ],
    ],
];
