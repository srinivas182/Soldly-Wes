<?php

/*
| The AI agent copilot (Sprint 14.5). Claude on Amazon Bedrock in Australia; drafts only, the
| agent always sends (decision 3).
*/
return [
    'model' => env('AI_MODEL_COPILOT', env('AI_MODEL_WRITER', 'claude-sonnet-5-5')),
    'fast_model' => env('AI_MODEL_COPILOT_FAST', env('AI_MODEL_CHECKER', 'claude-haiku-5-5')),

    // Requests per agent per month, by plan (decision 4). The brief and searches don't count.
    'allowance' => ['starter' => 100, 'pro' => 500, 'network' => 1500],
    'topup' => ['requests' => 500, 'price_cents' => (int) env('COPILOT_TOPUP_CENTS', 2500)],

    // Prompts and answers are kept this long for support, then deleted.
    'retention_days' => 30,

    // Voice notes: Amazon Transcribe in Sydney (decision 8). Audio is deleted once transcribed.
    'transcribe' => [
        'driver' => env('TRANSCRIBE_DRIVER', 'none'), // aws | none
        'region' => env('TRANSCRIBE_REGION', 'ap-southeast-2'),
        'bucket' => env('TRANSCRIBE_BUCKET'), // an S3 bucket in ap-southeast-2 for the short wait
        'key' => env('TRANSCRIBE_ACCESS_KEY_ID', env('BEDROCK_ACCESS_KEY_ID')),
        'secret' => env('TRANSCRIBE_SECRET_ACCESS_KEY', env('BEDROCK_SECRET_ACCESS_KEY')),
    ],
];
