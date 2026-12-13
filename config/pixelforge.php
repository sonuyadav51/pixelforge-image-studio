<?php

return [
    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    // One key per environment: each key has its own webhook URL, signing secret and usage report.
    'api_key' => env('PIXELFORGE_API_KEY'),
    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // Reject webhook signatures older than this many seconds (replay protection).
    'webhook_tolerance' => (int) env('PIXELFORGE_WEBHOOK_TOLERANCE', 300),

    // What we add on top of Pixelforge's cost.
    'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),

    // Abuse limits for a public demo. Pixelforge allows 500 generations per UTC day for the whole
    // account, so one user must not be able to use them all up.
    'user_daily_limit' => (int) env('PIXELFORGE_USER_DAILY_LIMIT', 30),

    // And for the whole app together, kept below the account's 500 so a few accounts cannot use it all.
    'app_daily_limit' => (int) env('PIXELFORGE_APP_DAILY_LIMIT', 400),

    // Pixelforge allows 60 requests per minute for the whole account. We stay under it ourselves:
    // all calls share this budget, and background checks (polling, Check now, usage) get at most
    // the second number, so submits always have room.
    'app_requests_per_minute' => (int) env('PIXELFORGE_APP_REQUESTS_PER_MINUTE', 50),
    'background_requests_per_minute' => (int) env('PIXELFORGE_BACKGROUND_REQUESTS_PER_MINUTE', 25),

    // Fake "Buy credits" cannot take a balance above this many dollars.
    'max_balance_dollars' => (int) env('MAX_BALANCE_DOLLARS', 50),

    // Uploaded reference images: where they go ("r2" in production, "public" locally) and their limits.
    'reference_uploads' => [
        'disk' => env('REFERENCE_UPLOADS_DISK', 'public'),
        'max_kilobytes' => 5120,
        'min_pixels' => 64,
        'max_pixels' => 4096,
        'per_user_per_day' => 30,
        // Uploads never used in a generation are deleted after this many hours.
        'unused_retention_hours' => 24,
    ],

    // How long to cache GET /v1/pricing.
    'pricing_cache_seconds' => 600,

    // Log channel for API calls, retries, webhooks and charges ("null" in tests).
    'log_channel' => env('PIXELFORGE_LOG_CHANNEL', 'pixelforge'),
];
