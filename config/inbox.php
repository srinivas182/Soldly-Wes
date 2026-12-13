<?php

/*
| The unified inbox (Sprint 6.1). Email in arrives through Amazon SES email receiving in Sydney
| (ap-southeast-2): SES stores each email in S3 (Sydney) and notifies SoldSolo through SNS.
*/

return [
    /* Domain for reply and relay addresses, e.g. in.soldsolo.com.au (MX → SES Sydney). */
    'inbound_domain' => env('SOLDLY_INBOUND_DOMAIN', env('SOLDLY_ENQUIRY_RELAY_DOMAIN')),

    /* The SNS topic SES publishes received emails to; anything else is refused. */
    'sns_topic_arn' => env('SOLDLY_INBOUND_SNS_TOPIC'),
    // Amazon SES delivery reports (bounces and complaints) through SNS (Sprint 33.6).
    'ses_events_topic_arn' => env('SES_EVENTS_TOPIC_ARN', ''),

    /* Where SES stores emails too large to include in the notification. */
    's3' => [
        'region' => env('SOLDLY_INBOUND_S3_REGION', 'ap-southeast-2'),
        'key' => env('SOLDLY_INBOUND_S3_KEY'),
        'secret' => env('SOLDLY_INBOUND_S3_SECRET'),
    ],

    /* Default minutes a buyer should wait for an answer in business hours. */
    'response_target_minutes' => 15,
    'seller_response_target_minutes' => 60,

    /* Business hours for nudges, in the agency's (or Sydney) time. */
    'business_hours' => ['start' => 8, 'end' => 18, 'days' => [1, 2, 3, 4, 5, 6]],

    /* Message bodies are deleted this many years after the listing is sold or withdrawn (or, without a listing, after the last message). Counts stay for reports. */
    'retention_years' => 2,

    /* A new enquiry from the same buyer about the same listing joins the open conversation for this long. */
    'thread_days' => 30,
];
