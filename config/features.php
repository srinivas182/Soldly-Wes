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
    'property_card' => [
        'description' => 'Property Card: the owner\'s own record of their home, room by room (Sprint 72)',
        // Off on the real site until Wes approves; on in the demo so the team can test it.
        'enabled' => (bool) env('FEATURE_PROPERTY_CARD', env('SOLDLY_DEMO', false)),
    ],
    'property_card_sre' => [
        'description' => 'Property Card: "Keep my card on SRE too" (Sprint 72.9)',
        // Off everywhere, the demo too, until SRE's door is open and Wes says yes.
        'enabled' => (bool) env('FEATURE_PROPERTY_CARD_SRE', false),
    ],
];
