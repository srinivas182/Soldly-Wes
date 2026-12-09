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
        /* Soldly's two-way mobile number (E.164) for conversations, and its WhatsApp sender. */
        'sms_from' => env('TWILIO_SMS_FROM'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
        /* Meta-approved template for a reply sent more than 24 hours after the buyer last wrote. */
        'whatsapp_reopen_template' => env('TWILIO_WHATSAPP_REOPEN_TEMPLATE'),
    ],

    /*
    | Alphanumeric sender name for one-way service messages (reminders). Only used once it is on the
    | ACMA SMS Sender ID Register; until then, the Soldly number sends them so they are not
    | marked "Unverified".
    */
    'sender_id' => env('SOLDLY_SMS_SENDER_ID', 'Soldly'),
    'sender_id_registered' => (bool) env('SOLDLY_SMS_SENDER_ID_REGISTERED', false),

    /* No automated (non-reply) messages outside these hours, in the buyer's time (Sydney by default). */
    'quiet_hours' => ['start' => 20, 'end' => 8],

    /* WhatsApp lets businesses reply freely for this long after the buyer's last message. */
    'whatsapp_window_hours' => 24,
];
