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

    // How long to cache GET /v1/pricing.
    'pricing_cache_seconds' => 600,
];
