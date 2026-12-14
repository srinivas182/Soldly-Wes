<?php

/* Paid ads (Sprint 33.8). Soldly's own ad accounts; agencies can connect theirs instead. Until
 * these are set, ads run in test mode: the plan and preview, no spend. */
return [
    'meta' => [
        'base_url' => env('META_ADS_API_URL', 'https://graph.facebook.com/v21.0'),
        'account_id' => env('META_ADS_ACCOUNT_ID', ''),
        'token' => env('META_ADS_TOKEN', ''),
        'page_id' => env('META_ADS_PAGE_ID', ''),
        // Property ads go in Meta's housing category: wide radius, no age or gender targeting.
        'special_ad_category' => env('META_ADS_SPECIAL_CATEGORY', 'HOUSING'),
    ],
    'google' => [
        'base_url' => env('GOOGLE_ADS_API_URL', 'https://googleads.googleapis.com/v18'),
        'customer_id' => env('GOOGLE_ADS_CUSTOMER_ID', ''),
        'manager_id' => env('GOOGLE_ADS_MANAGER_ID', ''),
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN', ''),
        'client_id' => env('GOOGLE_ADS_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET', ''),
        'refresh_token' => env('GOOGLE_ADS_REFRESH_TOKEN', ''),
        'business_name' => env('GOOGLE_ADS_BUSINESS_NAME', (env('SOLDLY_BRAND_NAME', 'Soldly'))),
    ],
    // Soldly's margin on spend through its accounts, unless set in admin (owner decision 2).
    'margin_percent' => 15,
];
