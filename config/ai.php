<?php

/*
| AI for the Listing Studio. Claude on Amazon Bedrock with the Australian cross-region
| inference profiles, so requests are processed only in Sydney and Melbourne. "none" switches
| AI off (the studio says so); tests use a fake.
*/
return [
    'driver' => env('AI_DRIVER', 'none'), // bedrock | anthropic | none (also set in Admin › Integrations, Sprint 28.1)

    'bedrock' => [
        'region' => env('BEDROCK_REGION', 'ap-southeast-2'),
        'key' => env('BEDROCK_ACCESS_KEY_ID'),
        'secret' => env('BEDROCK_SECRET_ACCESS_KEY'),
    ],

    // Claude API (direct), Sprint 28.1: processed outside Australia ("global"), so Bedrock stays the default.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'url' => env('ANTHROPIC_API_URL', 'https://api.anthropic.com/v1/messages'),
    ],

    // Claude API model ids (owner decision 13 Dec 2026: the Claude API directly). Writing uses a
    // Sonnet-class model; photo features and checks a Haiku-class one, to keep the cost per listing to
    // cents. With Bedrock, set AI_MODEL_* to the Australian inference profile ids instead.
    // 19 Dec 2026: Sonnet 4.5 was retired on 30 Nov 2026 (the AI writer and Ask Soldly stopped answering).
    'models' => [
        'writer' => env('AI_MODEL_WRITER', 'claude-sonnet-5-5'),
        'checker' => env('AI_MODEL_CHECKER', 'claude-haiku-5-5'),
        // Used when Anthropic says a model no longer exists (retired), so AI features keep working until
        // the settings are updated. The switch is logged as an error.
        'fallback' => env('AI_MODEL_FALLBACK', 'claude-sonnet-5-5'),
    ],

    // The buyer assistant (Sprint 6.4): a fast model, a daily cap per listing, and per buyer.
    'assistant' => [
        'model' => env('AI_MODEL_ASSISTANT', env('AI_MODEL_CHECKER', 'claude-haiku-5-5')),
        'per_listing_daily' => (int) env('AI_ASSISTANT_PER_LISTING_DAILY', 150),
        'per_conversation_daily' => 20,
    ],

    // Website pages (Sprint 30.6): AI drafts, rewrites and reviews a month per site, unless the
    // agency's website tier sets its own allowance (Sprint 30.7).
    'site_monthly_limit' => (int) env('AI_SITE_MONTHLY_LIMIT', 40),

    // Fair use: AI writing requests per listing (photo feature checks count too).
    'per_listing_limit' => (int) env('AI_PER_LISTING_LIMIT', 30),

    // Photos sent for feature suggestions (medium size, about 800 pixels).
    'max_photos_for_features' => 10,
    // Sprint 71.2: photos and PDF documents sent with "Write it for me" (a larger PDF is left out).
    'max_photos_for_writing' => 8,
    'max_document_bytes' => 4_000_000,
];
