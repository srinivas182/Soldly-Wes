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

    /*
    | "Connect Soldly" from socialrealestate.ai (Sprint 63.1), set up by soldly:sre:connect-install.
    | connect_url: SRE's page that starts the connection; the button on Soldly's socialrealestate.ai page
    | opens it, so connecting from Soldly or from SRE ends on the same approval screen.
    */
    'connect_redirect_uris' => array_values(array_filter(array_map('trim', explode(',', (string) env('SRE_CONNECT_REDIRECT_URIS', 'https://socialrealestate.ai/integrations/soldly/callback'))))),
    'connect_webhook_url' => env('SRE_CONNECT_WEBHOOK_URL', 'https://socialrealestate.ai/api/integrations/soldly/webhooks'),
    'connect_url' => env('SRE_CONNECT_URL', 'https://socialrealestate.ai/integrations/soldly/connect'),

    /*
    | SRE packages ordered from a listing (Sprint 31.2): 'api' uses SRE's packages and orders API,
    | 'stub' a stand-in with the agreed shape (tests and demo). On the live site the picker only
    | shows once the admin switches it on (setting sre.packages_enabled).
    */
    'packages_driver' => env('SRE_PACKAGES_DRIVER', 'api'),

    /* Agent accounts created with consent (Sprint 31.3): 'api' or 'stub' (tests and demo). */
    'accounts_driver' => env('SRE_ACCOUNTS_DRIVER', 'api'),

    /* Where the monthly SRE statement goes when it is closed (Sprint 32.1). */
    'statements_email' => env('SRE_STATEMENTS_EMAIL'),

    /*
    | SRE as a separate partner business (Sprint 43.1): shown in the footer, on SRE panels, in the
    | privacy notice and by Ask Soldly. HQ sets these on the Integrations page.
    */
    'partner' => [
        'website' => env('SRE_WEBSITE', 'https://socialrealestate.ai'),
        'legal_name' => env('SRE_LEGAL_NAME'),
        'abn' => env('SRE_ABN'),
        'support_email' => env('SRE_SUPPORT_EMAIL'),
        'logo_url' => env('SRE_LOGO_URL'),
    ],

    /* Members keep the discount this many days after their SRE plan lapses. */
    'grace_days' => 7,
];
