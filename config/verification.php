<?php

/*
| Sprint 7.3: buyer ID checks and finance proof. Results only: SoldSolo never stores ID numbers or
| images. See docs/integrations/buyer-verification.md.
*/

return [
    /* ConnectID (Australian Payments Plus): verify with your bank. */
    'connectid' => [
        'client_id' => env('CONNECTID_CLIENT_ID'),
        /* PEM text or a file path; PS256 signing key registered with ConnectID. */
        'signing_key' => env('CONNECTID_SIGNING_KEY'),
        'signing_kid' => env('CONNECTID_SIGNING_KID'),
        /* Mutual TLS transport certificate, key and the ConnectID CA (file paths). */
        'transport_cert' => env('CONNECTID_TRANSPORT_CERT'),
        'transport_key' => env('CONNECTID_TRANSPORT_KEY'),
        'ca_cert' => env('CONNECTID_CA_CERT'),
        'participants_uri' => env('CONNECTID_PARTICIPANTS_URI'),
        'redirect_uri' => env('CONNECTID_REDIRECT_URI'),
        'purpose' => 'Verify your identity for your offer on a property',
    ],

    /* Document check against the DVS, through a hosted provider (decision 4: provider to be confirmed). */
    'document' => [
        'base_url' => env('SOLDLY_DOCUMENT_CHECK_URL'),
        'api_key' => env('SOLDLY_DOCUMENT_CHECK_KEY'),
        'webhook_secret' => env('SOLDLY_DOCUMENT_CHECK_SECRET'),
    ],

    /* How long a verified ID is reused for the same buyer's offers. */
    'valid_months' => 12,

    /* Pre-approval letters and proof of funds are deleted after this many days. */
    'finance_keep_days' => 90,

    'models' => [
        'finance_reader' => env('AI_MODEL_FINANCE', env('AI_MODEL_CHECKER', 'au.anthropic.claude-haiku-4-5-20251001-v1:0')),
    ],
];
