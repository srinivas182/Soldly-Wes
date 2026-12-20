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

    // Voice: OpenAI first, then Amazon Transcribe in Sydney (owner decision, 20 Dec 2026; Sprint 50.12). Soldly keeps
    // no audio. auto = OpenAI, then Amazon, whichever is set up; openai, aws or none pick one.
    'transcribe' => [
        'driver' => env('TRANSCRIBE_DRIVER', 'auto'), // auto | openai | aws | none
        'openai' => [
            'key' => env('OPENAI_API_KEY'),
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'model' => env('TRANSCRIBE_OPENAI_MODEL', 'gpt-4o-mini-transcribe'),
        ],
        'region' => env('TRANSCRIBE_REGION', 'ap-southeast-2'),
        'bucket' => env('TRANSCRIBE_BUCKET'), // an S3 bucket in ap-southeast-2 for the short wait
        'key' => env('TRANSCRIBE_ACCESS_KEY_ID', env('BEDROCK_ACCESS_KEY_ID')),
        'secret' => env('TRANSCRIBE_SECRET_ACCESS_KEY', env('BEDROCK_SECRET_ACCESS_KEY')),
    ],
];
