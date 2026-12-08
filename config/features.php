<?php

/*
|--------------------------------------------------------------------------
| Feature flags
|--------------------------------------------------------------------------
|
| Every switchable feature and its default. Super admins can change the platform
| setting and switch a feature on or off for single agencies; those choices are
| stored in the database and take precedence over the defaults here.
|
*/

return [
    'ai_listing_studio' => [
        'description' => 'AI Listing Studio for sellers and agents',
        'enabled' => false,
    ],
    'agency_storefronts' => [
        'description' => 'Branded agency storefronts',
        'enabled' => false,
    ],
    'portal_syndication' => [
        'description' => 'Publishing listings to realestate.com.au, Domain and other portals',
        'enabled' => false,
    ],
    'feed_api' => [
        'description' => 'Listings Feed API for partner portals',
        'enabled' => false,
    ],
    'offers_room' => [
        'description' => 'Digital offers room',
        'enabled' => false,
    ],
];
