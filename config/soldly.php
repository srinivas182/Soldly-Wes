<?php

return [

    /*
    | First super admin, created by the database seeder. They must set up two-step
    | login on first sign-in. Leave the password empty to generate a random one.
    */
    'admin' => [
        'email' => env('SOLDLY_ADMIN_EMAIL', 'admin@soldly.test'),
        'password' => env('SOLDLY_ADMIN_PASSWORD'),
    ],

    /*
    | Seed the demo agency, team, sellers, buyer and listings from the approved mockups.
    */
    'demo_data' => (bool) env('SOLDLY_DEMO_DATA', false),

    /*
    | Where enquiries from the public site are sent.
    */
    'contact' => [
        'enquiries_email' => env('SOLDLY_ENQUIRIES_EMAIL', 'hello@soldly.test'),
        'support_email' => env('SOLDLY_SUPPORT_EMAIL', 'help@soldly.test'),
        'privacy_email' => env('SOLDLY_PRIVACY_EMAIL', 'privacy@soldly.test'),
    ],

    /*
    | The business that operates Soldly, shown in the legal pages. Set legal.reviewed=true
    | once a lawyer has approved the privacy policy, terms and collection notice; until then
    | those pages show a "draft" notice.
    */
    'legal' => [
        'entity_name' => env('SOLDLY_LEGAL_ENTITY', 'the operator of Soldly'),
        'abn' => env('SOLDLY_ABN'),
        'reviewed' => (bool) env('SOLDLY_LEGAL_REVIEWED', false),
        'updated' => '9 December 2026',
    ],

];
