<?php

/*
| SMS and WhatsApp (Sprint 6.2) through Twilio's Australian region (AU1): requests go to the
| Sydney edge, and message data is processed and stored in Australia.
*/

return [
    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'base_url' => env('TWILIO_API_URL', 'https://api.sydney.au1.twilio.com'),
        /* SoldSolo's two-way mobile number (E.164) for conversations, and its WhatsApp sender. */
        'sms_from' => env('TWILIO_SMS_FROM'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
        /* Meta-approved template for a reply sent more than 24 hours after the buyer last wrote. */
        'whatsapp_reopen_template' => env('TWILIO_WHATSAPP_REOPEN_TEMPLATE'),
    ],

    /*
    | The AI phone line for each listing (Sprint 16.2). Dedicated Australian numbers need Twilio's
    | regulatory bundle and address for Australia. The shared number takes a 4-digit listing code.
    */
    'voice' => [
        'shared_number' => env('TWILIO_VOICE_SHARED_NUMBER'),
        'bundle_sid' => env('TWILIO_AU_BUNDLE_SID'),
        'address_sid' => env('TWILIO_AU_ADDRESS_SID'),
        'voice' => env('TWILIO_VOICE', 'Polly.Olivia-Neural'), // Australian English neural voice
        'language' => 'en-AU',
        'minutes_included' => (int) env('VOICE_MINUTES_PER_LISTING', 300),
        'max_turns' => 10,
        'release_after_days' => 30, // keep a closed listing's number this long, saying it has sold
        // Sprint 71.5: private sellers' numbers. Calls are put through to the seller in these hours (their listing's
        // time zone); outside them, or when the seller doesn't take the call, the AI answers.
        'private_hours' => ['from' => '08:00', 'to' => '20:00'],
        // Twilio's Australian list prices in US$ (checked 31 Dec 2026), for HQ's monthly cost per number.
        'costs_usd' => ['number_month' => 8.25, 'receive_minute' => 0.01, 'forward_minute' => 0.075, 'text_out' => 0.0515, 'text_in' => 0.0075],
        // Sprint 73.1: who supplies private sellers' numbers and the shared number (HQ > Integrations > Private numbers).
        'provider' => env('PHONE_PROVIDER', 'twilio'),
        // List prices in US$ (checked 2 Jan 2027), per provider, for HQ's costs and Wes's choice.
        'provider_costs_usd' => [
            'twilio' => ['number_month' => 8.25, 'receive_minute' => 0.01, 'forward_minute' => 0.075, 'text_out' => 0.0515, 'text_in' => 0.0075],
            'plivo' => ['number_month' => 5.00, 'receive_minute' => 0.0075, 'forward_minute' => 0.073, 'text_out' => 0.0451, 'text_in' => 0.003],
        ],
    ],

    /*
    | Plivo (Sprint 73.1), the second provider for private sellers' numbers. Its application (set up in Plivo's
    | console) points answer, hangup and message URLs at SoldSolo; numbers bought for listings are linked to it.
    */
    'plivo' => [
        'auth_id' => env('PLIVO_AUTH_ID'),
        'auth_token' => env('PLIVO_AUTH_TOKEN'),
        'base_url' => env('PLIVO_API_URL', 'https://api.plivo.com'),
        'app_id' => env('PLIVO_APP_ID'),
        'shared_number' => env('PLIVO_SHARED_NUMBER'),
        'compliance_id' => env('PLIVO_AU_COMPLIANCE_ID'),
        'voice' => env('PLIVO_VOICE', 'Polly.Nicole'), // Australian English
    ],

    /*
    | Alphanumeric sender name for one-way service messages (reminders). Only used once it is on the
    | ACMA SMS Sender ID Register; until then, the SoldSolo number sends them so they are not
    | marked "Unverified".
    */
    'sender_id' => env('SOLDLY_SMS_SENDER_ID', (env('SOLDLY_BRAND_NAME', 'Soldly'))),
    'sender_id_registered' => (bool) env('SOLDLY_SMS_SENDER_ID_REGISTERED', false),

    /* No automated (non-reply) messages outside these hours, in the buyer's time (Sydney by default). */
    'quiet_hours' => ['start' => 20, 'end' => 8],

    /* WhatsApp lets businesses reply freely for this long after the buyer's last message. */
    'whatsapp_window_hours' => 24,
];
