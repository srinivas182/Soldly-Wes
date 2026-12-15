<?php

/*
| The listing form. Feature names follow the portals' feature lists so they show as icons on
| realestate.com.au and Domain. Limits for media are used from Sprint 3.2.
*/
return [

    'features' => [
        'indoor' => [
            'air_conditioning' => 'Air conditioning',
            'ducted_heating' => 'Ducted heating',
            'heating' => 'Heating',
            'built_in_wardrobes' => 'Built-in wardrobes',
            'dishwasher' => 'Dishwasher',
            'study' => 'Study',
            'floorboards' => 'Floorboards',
            'open_fireplace' => 'Fireplace',
            'gym' => 'Gym',
            'alarm_system' => 'Alarm system',
            'intercom' => 'Intercom',
            'broadband' => 'Broadband internet',
            'pay_tv' => 'Pay TV access',
            'rumpus_room' => 'Rumpus room',
        ],
        'outdoor' => [
            'swimming_pool' => 'Swimming pool',
            'spa' => 'Spa',
            'balcony' => 'Balcony',
            'deck' => 'Deck',
            'courtyard' => 'Courtyard',
            'outdoor_entertaining' => 'Outdoor entertaining area',
            'fully_fenced' => 'Fully fenced',
            'garden' => 'Garden',
            'remote_garage' => 'Remote garage',
            'secure_parking' => 'Secure parking',
            'shed' => 'Shed',
            'tennis_court' => 'Tennis court',
        ],
        'eco' => [
            'solar_panels' => 'Solar panels',
            'solar_hot_water' => 'Solar hot water',
            'water_tank' => 'Water tank',
            'greywater_system' => 'Greywater system',
            'high_energy_efficiency' => 'High energy efficiency',
            'heat_pump' => 'Heat pump hot water',
        ],
        'accessibility' => [
            'step_free_entry' => 'Step-free entry',
            'wide_doorways' => 'Wide doorways',
            'accessible_bathroom' => 'Accessible bathroom',
            'lift' => 'Lift',
        ],
    ],

    /*
    | Where files are kept: "local" (private disk, for development) or "spaces" (DigitalOcean
    | Spaces in Sydney, for staging and production).
    */
    'store' => env('SOLDLY_MEDIA_STORE', 'local'),
    'spaces' => [
        'bucket' => env('SPACES_BUCKET'),
        'region' => env('SPACES_REGION', 'syd1'),
        'key' => env('SPACES_KEY'),
        'secret' => env('SPACES_SECRET'),
        'endpoint' => env('SPACES_ENDPOINT', ''),
        // Sprint 42.4: the bucket's CDN address, for public files such as Academy videos
        // (for example https://soldly-media.syd1.cdn.digitaloceanspaces.com). Empty: worked out from bucket and region.
        'cdn' => env('SPACES_CDN', ''),
    ],

    /* AI photo enhancement (Sprint 44.1): Autoenhance, set on the Integrations page. */
    'autoenhance' => [
        'key' => env('AUTOENHANCE_KEY'),
        'base' => env('AUTOENHANCE_BASE', 'https://api.autoenhance.ai'),
        'credits_per_photo' => 4, // AI credits an agency uses per enhanced photo (Autoenhance charges about $0.32)
    ],

    'media' => [
        'max_photos' => (int) env('SOLDLY_MAX_PHOTOS', 50),
        'max_floor_plans' => (int) env('SOLDLY_MAX_FLOOR_PLANS', 5),
        'max_documents' => (int) env('SOLDLY_MAX_DOCUMENTS', 10),
        'max_upload_kb' => 20480,
    ],
];
