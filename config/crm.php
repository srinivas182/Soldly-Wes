<?php

/*
| Sync with agencies' own CRMs (Sprint 14). SoldSolo's integrator or partner access for each CRM.
| A CRM without SoldSolo's access shows as "available soon" (decision 2).
*/
return [
    'vaultre' => [
        'url' => env('VAULTRE_API_URL', 'https://ap-southeast-2.api.vaultre.com.au/api/v1.3'),
        'api_key' => env('VAULTRE_API_KEY'), // SoldSolo's integrator key; also signs VaultRE's webhooks
        'daily_limit' => (int) env('VAULTRE_DAILY_LIMIT', 10000), // per key, shared by every agency
    ],
    'rex' => [
        'url' => env('REX_API_URL', 'https://api.rexsoftware.com/v1/rex'),
        'application' => env('REX_APPLICATION', (env('SOLDLY_BRAND_NAME', 'Soldly'))), // named in Rex's login, so agencies see who is calling
        'enabled' => (bool) env('REX_ENABLED', false), // after Rex's API terms are accepted and tested with an agency
    ],
    'agentbox' => [
        'url' => env('AGENTBOX_API_URL', 'https://api.agentboxcrm.com.au'),
        'enabled' => (bool) env('AGENTBOX_ENABLED', false), // after Reapit approves SoldSolo's integrator application
    ],
    'eagle' => [
        'url' => env('EAGLE_API_URL', 'https://www.eagleagent.com.au'),
        'client_id' => env('EAGLE_CLIENT_ID'), // SoldSolo's partner client, from MRI's partner agreement
        'client_secret' => env('EAGLE_CLIENT_SECRET'),
    ],
    // Calls per agency per hour, so one agency's first sync can't use everyone's allowance.
    'agency_hourly' => (int) env('CRM_AGENCY_HOURLY', 1200),
];
