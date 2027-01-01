<?php

/*
| The listing form. Feature names follow the portals' feature lists so they show as icons on
| realestate.com.au and Domain. Limits for media are used from Sprint 3.2.
*/
return [

    /*
    | Property features (Sprint 71.1, Wes's minutes of 31 Dec 2026): the same groups, headings and items as
    | socialrealestate.ai, in its order, so a listing moves there with nothing lost. Codes from before keep their
    | meaning (no listing loses a feature); SRE's abbreviations are written out in plain words.
    */
    'features' => [
        'general' => [
            'architect_design' => 'Architect designed',
            'building_awards' => 'Building awards',
            'high_energy_efficiency' => 'Energy rated',
            'heritage_home' => 'Heritage home',
            'new_home' => 'New home',
            'off_grid' => 'Off grid',
            'one_storey' => 'One storey',
            'two_storey' => 'Two storey',
            'tiny_home' => 'Tiny home',
            'city_views' => 'City views',
            'country_views' => 'Country views',
            'hill_views' => 'Hill views',
            'water_views' => 'Water views',
            'waterfront' => 'Waterfront',
            'three_phase_power' => '3 phase power',
            'mains_power' => 'Mains power',
            'gas_hot_water' => 'Gas hot water',
            'electric_hot_water' => 'Electric hot water',
            'solar_hot_water' => 'Solar hot water',
            'heat_pump' => 'Heat pump hot water',
            'solar_battery' => 'Solar battery',
            'solar_panels' => 'Solar panels',
            'mains_water' => 'Mains water',
            'mains_gas' => 'Mains gas',
            'mains_sewer' => 'Mains sewer',
            'septic_system' => 'Septic system',
            'double_glazing' => 'Double glazing',
            'open_fireplace' => 'Open fireplace',
            'swimming_pool' => 'Swimming pool',
            'greywater_system' => 'Grey water system',
            'spa' => 'Spa',
            'water_tank' => 'Water tanks',
            'pet_friendly' => 'Pet friendly',
            'coastal_location' => 'Coastal location',
            'gym' => 'Home gym',
        ],
        'indoor' => [
            'alarm_system' => 'Alarm system',
            'built_in_wardrobes' => 'Built-in robes',
            'chefs_kitchen' => 'Chef\'s kitchen',
            'dishwasher' => 'Dishwasher',
            'ensuite' => 'Ensuite',
            'solid_timber_floors' => 'Solid timber floors',
            'intercom' => 'Intercom',
            'open_plan' => 'Open plan',
            'pay_tv' => 'Pay TV access',
            'newly_renovated' => 'Newly renovated',
            'rumpus_room' => 'Rumpus room',
            'smart_home' => 'Smart home',
            'wine_cellar' => 'Wine cellar',
            'butlers_pantry' => 'Butler\'s pantry',
            'mud_room' => 'Mud room',
            'walk_in_robe' => 'Walk-in robe',
            'kitchen_island' => 'Kitchen island',
            'study' => 'Study',
            'mezzanine' => 'Mezzanine floor',
            'floorboards' => 'Floorboards',
            'broadband' => 'Broadband internet',
        ],
        'outdoor' => [
            'covered_alfresco' => 'Covered alfresco',
            'balcony' => 'Balcony',
            'courtyard' => 'Courtyard',
            'deck' => 'Deck',
            'outdoor_entertaining' => 'Outdoor living',
            'fully_fenced' => 'Fully fenced',
            'off_street_parking' => 'Off-street parking',
            'shed' => 'Shed',
            'tennis_court' => 'Tennis court',
            'covered_parking' => 'Covered parking',
            'large_shed' => 'Shed 20 m² or more',
            'large_double_garage' => 'Large double lock-up garage',
            'secure_parking' => 'Secure parking',
            'workshop' => 'Workshop',
            'allocated_parking' => 'Allocated parking',
            'remote_garage' => 'Remote garage',
            'inground_pool' => 'In-ground pool',
            'garden' => 'Garden',
        ],
        'heating_cooling' => [
            'ceiling_fans' => 'Ceiling fans',
            'electric_in_slab' => 'Electric in-slab heating',
            'ducted_cooling' => 'Ducted cooling',
            'gas_ducted_heating' => 'Gas ducted heating',
            'hydronic_heating' => 'Hydronic heating',
            'gas_heating' => 'Gas heating',
            'ducted_heating' => 'Ducted heating',
            'split_system' => 'Split system air conditioning',
            'reverse_cycle' => 'Reverse cycle heating and cooling',
            'heating' => 'Heating',
            'wood_heating' => 'Wood heating',
            'evaporative_cooling' => 'Evaporative cooling',
            'air_conditioning' => 'Air conditioning',
        ],
        'accessibility' => [
            'step_free_entry' => 'Step-free entry',
            'lift' => 'Lift',
            'bathroom_rails' => 'Bathroom grab rails',
            'wide_doorways' => 'Wider doors',
            'roll_in_shower' => 'Roll-in shower',
            'accessible_parking' => 'Accessible parking',
            'disability_access' => 'Disability access',
            'accessible_bathroom' => 'Accessible bathroom',
            'lower_cabinets' => 'Lower cabinets',
            'non_slip_floor' => 'Non-slip floors',
            'ramped_access' => 'Ramped access',
        ],
        'nearby' => [
            'cafes' => 'Cafes',
            'cbd_access' => 'CBD access',
            'local_gym' => 'Local gym',
            'atm' => 'ATM',
            'alpine_region' => 'Alpine region',
            'beaches' => 'Beaches',
            'golf_course' => 'Golf course',
            'private_schools' => 'Private schools',
            'public_transport' => 'Public transport',
            'wineries' => 'Wineries',
            'childcare' => 'Childcare',
            'hospitals' => 'Hospitals and medical',
            'restaurants' => 'Restaurants',
            'food_coffee' => 'Food and coffee',
            'parks' => 'Parks and gardens',
            'supermarkets' => 'Supermarkets',
        ],
        'services' => [
            'mains_electricity' => 'Mains electricity',
            'three_phase' => 'Three-phase power',
            'mains_water_service' => 'Mains water',
            'sewerage' => 'Sewerage',
            'natural_gas' => 'Natural gas',
            'nbn' => 'NBN and internet',
            'mobile_coverage' => 'Mobile coverage',
            'stormwater' => 'Stormwater',
            'rainwater_tanks' => 'Rainwater tanks',
            'bore_water' => 'Bore water',
            'dam' => 'Dam',
            'septic' => 'Septic system',
            'off_grid_suitable' => 'Off-grid suitable',
            'solar_infrastructure' => 'Solar infrastructure',
        ],
        // Sprint 72.7: only offices and shops need these; the Studio shows them only for a commercial listing.
        'commercial' => [
            'boardroom' => 'Boardroom',
            'cbd_access' => 'CBD access',
            'fit_out_funding' => 'Fit-out funding',
            'freeway_access' => 'Freeway access',
            'lease_incentives' => 'Lease incentives',
            'loading_dock' => 'Loading docks',
            'outdoor_space' => 'Outdoor space',
            'shower_facilities' => 'Shower facilities',
            'signage_options' => 'Signage options',
        ],
    ],

    /* The headings for the groups above, as on socialrealestate.ai. */
    'feature_groups' => [
        'general' => 'General',
        'indoor' => 'Indoor',
        'outdoor' => 'Outdoor',
        'heating_cooling' => 'Heating and cooling',
        'accessibility' => 'Accessibility',
        'nearby' => 'Nearby',
        'services' => 'Services',
        'commercial' => 'Commercial',
    ],

    /*
    | What each accessibility item means (Sprint 71.1), shown to sellers when they pick it and to buyers on the
    | listing, so an item means the same on every listing.
    */
    'accessibility_meanings' => [
        'step_free_entry' => 'You can get from the street or parking to the front door and inside with no steps.',
        'lift' => 'A lift reaches the floor the home is on.',
        'bathroom_rails' => 'Grab rails are fitted by the toilet, shower or bath.',
        'wide_doorways' => 'Doorways are at least 850 mm wide, enough for a wheelchair.',
        'roll_in_shower' => 'The shower has no step or lip, so a wheelchair can roll in.',
        'accessible_parking' => 'A parking space wide enough to get a wheelchair in and out, close to the entry.',
        'disability_access' => 'The main rooms can be reached and used by a wheelchair user.',
        'accessible_bathroom' => 'A bathroom with room to turn a wheelchair, and a toilet and basin at a usable height.',
        'lower_cabinets' => 'Kitchen benches or cupboards are lower, so they can be used seated.',
        'non_slip_floor' => 'Floors in wet areas have a non-slip surface.',
        'ramped_access' => 'A ramp leads to the entry instead of steps.',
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
