<?php

/*
| Buyers and matching (Sprint 9). Saved searches, alerts and the matching score. Weights are
| tuned here: a change to a weight is a change and a test.
*/

return [

    /*
    | The four kinds of home a buyer picks, and the listing property types each one covers.
    */
    'type_groups' => [
        'house' => ['house', 'villa', 'duplex_semi_detached', 'terrace', 'acreage_semi_rural'],
        'unit' => ['unit', 'apartment', 'studio', 'flat', 'serviced_apartment', 'retirement', 'block_of_units'],
        'townhouse' => ['townhouse', 'villa', 'terrace'],
        'land' => ['residential_land', 'rural_land'],
    ],

    /* Without a radius, suburbs this close to a chosen suburb still match (with a lower score). */
    'nearby_km' => 5,

    /* A home only near (not in) the chosen suburbs scores at most this: a partial match. */
    'nearby_cap' => 60,

    /* The widest radius a buyer can choose. */
    'max_radius_km' => 30,

    /* Prices this far outside the budget still match, with a lower score; further is excluded. */
    'price_tolerance' => 0.10,

    /* A listing with this many fewer bedrooms than asked still matches (lower score). */
    'bedroom_slack' => 1,

    /*
    | The score, out of 100. Location, price, kind of home, rooms and land, must-haves and
    | keywords, and the buyer's own activity on SoldSolo. Nothing else is used: no age, gender,
    | background or bought data.
    */
    'weights' => [
        'location' => 30,
        'price' => 25,
        'type' => 15,
        'rooms' => 15,
        'features' => 10,
        'activity' => 5,
    ],

    'alerts' => [
        /* How many homes one digest email lists, strongest match first. */
        'digest_limit' => 20,
        /* Ask whether to keep a search nobody has opened for this many months... */
        'keep_months' => 12,
        /* ...and stop it this many days after asking, if there is no answer. */
        'keep_grace_days' => 30,
    ],

    /*
    | Sending homes to matched buyers (Sprint 9.3): only buyers who opted in and score at least
    | min_score; each buyer gets at most buyer_weekly_cap a week from everyone; previews reach at most
    | preview_weekly_cap buyers per listing per week.
    */
    'invitations' => [
        'min_score' => 70,
        'buyer_weekly_cap' => 3,
        'preview_weekly_cap' => 30,
    ],

    /* Web push (installable web app). Keys: php artisan soldly:push:keys */
    'push' => [
        'public_key' => env('SOLDLY_VAPID_PUBLIC_KEY', ''),
        'private_key' => env('SOLDLY_VAPID_PRIVATE_KEY', ''),
        'subject' => env('SOLDLY_VAPID_SUBJECT', ('mailto:support@'.env('SOLDLY_BRAND_DOMAIN', 'soldsolo.com.au'))),
        'ttl' => 86400,
    ],

];
