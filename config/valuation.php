<?php

/*
| Price estimates and address lookup (Sprint 1.3).
|
| Estimates come from the providers in `estimators`, tried in order. Australian estimate data
| is licensed: Wes chooses the production provider before launch. The open-data suburb median
| is the fallback and is always labelled as a suburb median, never as a property estimate.
*/

return [

    'estimators' => array_values(array_filter(explode(',', (string) env('VALUATION_ESTIMATORS', 'domain,suburb_median')))),

    /** Estimates are cached per address and property details for this many days. */
    'cache_days' => (int) env('VALUATION_CACHE_DAYS', 7),

    /** Suburb medians older than this are not used. */
    'median_max_age_months' => 18,

    /** Range shown around a suburb median (+/- this share). */
    'median_spread' => 0.15,

    'domain' => [
        'client_id' => env('DOMAIN_API_CLIENT_ID'),
        'client_secret' => env('DOMAIN_API_CLIENT_SECRET'),
        'token_url' => env('DOMAIN_API_TOKEN_URL', 'https://auth.domain.com.au/v1/connect/token'),
        /** Use https://api.domain.com.au/sandbox for sandbox sign-off. */
        'base_url' => env('DOMAIN_API_BASE_URL', 'https://api.domain.com.au'),
        'scopes' => 'api_properties_read',
        /**
         * Domain's documented example returns prices such as 327500000. Confirm the unit during
         * sandbox sign-off; prices are divided by this number to get dollars.
         */
        'price_divisor' => (int) env('DOMAIN_API_PRICE_DIVISOR', 100),
    ],

    'address' => [
        /** gnaf (our own search), addressfinder, or suburbs (suburb names only). */
        'driver' => env('ADDRESS_LOOKUP_DRIVER', 'suburbs'),
        'fallback' => env('ADDRESS_LOOKUP_FALLBACK', 'suburbs'),
        'gnaf_index' => env('GNAF_INDEX', 'addresses'),
        'addressfinder' => [
            'key' => env('ADDRESSFINDER_KEY'),
            'secret' => env('ADDRESSFINDER_SECRET'),
            'url' => 'https://api.addressfinder.io/api/au/address/autocomplete',
        ],
    ],

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST'),
        'key' => env('MEILISEARCH_KEY'),
    ],

];
