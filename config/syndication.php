<?php

return [
    /*
    | The licensed partner agency whose portal accounts carry private sales on SoldSolo's own
    | storefront (the portals accept listings only from agencies).
    */
    'house_agency_id' => env('SOLDLY_HOUSE_AGENCY_ID'),

    /*
    | Optional domain for enquiry relay addresses (listing-<id>@<domain>). When set, portal
    | enquiries by email come back to SoldSolo (Sprint 6 inbox) instead of going to the agency.
    */
    'enquiry_relay_domain' => env('SOLDLY_ENQUIRY_RELAY_DOMAIN'),

    /* Withdrawn and sold listings stay in pull feeds this long so portals see the change. */
    'feed_tail_days' => 30,

    /*
    | realestate.com.au partner platform (SoldSolo as an approved listing provider). Addresses are
    | confirmed from REA's partner documentation when access is granted; until the keys are set,
    | listings for REA stay queued with "Waiting for realestate.com.au access".
    */
    'rea' => [
        'token_url' => env('REA_TOKEN_URL', 'https://api.realestate.com.au/oauth/token'),
        'upload_url' => env('REA_UPLOAD_URL', 'https://api.realestate.com.au/listing/v1/upload'),
        'report_url' => env('REA_REPORT_URL', 'https://api.realestate.com.au/listing/v1/upload'),
        'leads_url' => env('REA_LEADS_URL', 'https://api.realestate.com.au/lead/v1/enquiries'),
        'client_id' => env('REA_CLIENT_ID'),
        'client_secret' => env('REA_CLIENT_SECRET'),
    ],

    /*
    | Listing Loop (Sprint 13.5): pre-market and off-market listings through Listing Loop's API
    | for listing providers. Needs SoldSolo's provider agreement (Sprint 13 decision 9); until the
    | key is set the connector shows as "available soon". The request shapes are confirmed from
    | Listing Loop's documentation when access is granted.
    */
    'listing_loop' => [
        'api_url' => env('LISTING_LOOP_API_URL', 'https://api.listingloop.com.au/v1'),
        'api_key' => env('LISTING_LOOP_API_KEY'),
    ],

    /* Domain Listing Management API (also Allhomes and commercialrealestate.com.au). */
    'domain' => [
        'token_url' => env('DOMAIN_TOKEN_URL', 'https://auth.domain.com.au/v1/connect/token'),
        'api_url' => env('DOMAIN_API_URL', 'https://api.domain.com.au'),
        'client_id' => env('DOMAIN_CLIENT_ID'),
        'client_secret' => env('DOMAIN_CLIENT_SECRET'),
        // Part of the webhook address registered with Domain; requests without it are refused.
        'webhook_token' => env('DOMAIN_WEBHOOK_TOKEN'),
    ],

    /* Sending: attempts and the wait before each retry (seconds). */
    'tries' => 5,
    'backoff' => [60, 300, 900, 3600],
];
