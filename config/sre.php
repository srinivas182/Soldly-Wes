<?php

/*
| socialrealestate.ai (SRE), the property portal built by MCS (Sprint 5.2b). Contract:
| docs/integrations/socialrealestate-ai.md. Discount percentages are platform settings
| (config/settings.php, changeable in the admin area), not here.
*/

return [
    'base_url' => rtrim((string) env('SRE_BASE_URL', 'https://socialrealestate.ai'), '/'),

    /* SoldSolo's client on SRE: account linking (OAuth with PKCE) and plan lookups (client credentials). */
    'client_id' => env('SRE_CLIENT_ID', 'soldly'),
    'client_secret' => env('SRE_CLIENT_SECRET'),

    /* Shared secret SRE signs its events to SoldSolo with (SoldSolo-Signature format). */
    'events_secret' => env('SRE_EVENTS_SECRET'),

    /* Where SoldSolo sends SRE its listing webhooks (set up by soldly:sre:install). */
    'webhook_url' => env('SRE_WEBHOOK_URL', 'https://socialrealestate.ai/api/partner/v1/soldly/events'),

    /* Members keep the discount this many days after their SRE plan lapses. */
    'grace_days' => 7,
];
