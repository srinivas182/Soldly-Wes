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

];
