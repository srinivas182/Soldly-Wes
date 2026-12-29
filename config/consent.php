<?php

/*
| Wording shown when people agree to something. Bump the version whenever the text changes;
| each consent record stores the version and the text it was given against.
*/

return [

    'collection_notice' => [
        'version' => '2026-12-09',
        'text' => ('I have read the collection notice and agree to '.env('SOLDLY_BRAND_NAME', 'Soldly').' using my details to provide the service I asked for.'),
    ],

    'marketing' => [
        'version' => '2026-12-09',
        'text' => 'Send me tips and news about selling my home. I can unsubscribe at any time.',
    ],
    // A buyer's sign-up on Soldly Homes (story test, 29 Dec 2026).
    'buyer_marketing' => [
        'version' => '2026-12-29',
        'text' => 'Email me homes that match what I want, and tips for buying. I can unsubscribe at any time.',
    ],

    'buyer_alerts' => [
        'version' => '2026-12-09',
        'text' => 'Email me when homes that match my search come up for sale. I can stop at any time.',
    ],

    'appraisal_request' => [
        'version' => '2026-12-09',
        'text' => 'Pass my details to this agency so an agent can contact me about an appraisal.',
    ],
    // Find an agent on the main site (Sprint 29.3): only the agents or agency the owner picked.
    // "Match me with agents" (Sprint 29.5): only the first three agents to accept.
    'main_appraisal_match' => [
        'version' => '2026-12-13',
        'text' => 'Share my details with up to three agents who cover my suburb and accept my request first. Until they accept, agents see only my suburb, the type of home and when I might sell.',
    ],
    'agent_services' => [
        'version' => '2027-03-16',
        'text' => 'Share my details with this agent so they can contact me about selling. Nobody else receives them.',
    ],
    'main_appraisal_request' => [
        'version' => '2026-12-13',
        'text' => 'Share my details with the agents (or agency) I picked, so they can contact me about an appraisal. Nobody else receives them.',
    ],

    'property_tracking' => [
        'version' => '2026-12-09',
        'text' => 'Email me an updated price estimate for this property once a month. I can stop at any time.',
    ],

];
