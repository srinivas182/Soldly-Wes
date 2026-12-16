<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        /** Signing secrets of the platform and Connect webhook endpoints, comma separated. */
        'webhook_secrets' => array_values(array_filter(explode(',', (string) env('STRIPE_WEBHOOK_SECRETS', '')))),
        /** Fee per seller payment on agency storefronts, in basis points (0 at launch). */
        'application_fee_bps' => (int) env('STRIPE_APPLICATION_FEE_BPS', 0),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    // ABN Lookup web service (Australian Business Register). Free GUID from abr.business.gov.au.
    'abr' => [
        'guid' => env('ABR_GUID'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Phone app push (Sprint 15B.2): the Firebase service account JSON, base64 or raw. Off when empty.
    'fcm' => [
        'service_account' => env('FCM_SERVICE_ACCOUNT'),
    ],
    // App links (Sprint 15B.3); Admin → Phone apps overrides these once filled in.
    'mobile' => [
        'app_id' => env('SOLDLY_APP_ID'),
        'android_sha256' => env('SOLDLY_APP_ANDROID_SHA256'),
        'apple_team_id' => env('SOLDLY_APP_APPLE_TEAM_ID'),
    ],

];
