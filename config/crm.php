<?php

/*
| Sync with agencies' own CRMs (Sprint 14). Soldly's integrator or partner access for each CRM.
| A CRM without Soldly's access shows as "available soon" (decision 2).
*/
return [
    'vaultre' => [
        'url' => env('VAULTRE_API_URL', 'https://ap-southeast-2.api.vaultre.com.au/api/v1.3'),
        'api_key' => env('VAULTRE_API_KEY'), // Soldly's integrator key; also signs VaultRE's webhooks
        'daily_limit' => (int) env('VAULTRE_DAILY_LIMIT', 10000), // per key, shared by every agency
    ],
    // Calls per agency per hour, so one agency's first sync can't use everyone's allowance.
    'agency_hourly' => (int) env('CRM_AGENCY_HOURLY', 1200),
];
