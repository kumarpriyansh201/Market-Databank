<?php

return [
    'enabled' => (bool) env('HOSTED_DEMO_MODE', false),
    'email_enabled' => (bool) env('HOSTED_DEMO_EMAIL_ENABLED', false),
    'scheduling_enabled' => (bool) env('HOSTED_DEMO_SCHEDULING_ENABLED', false),
    'uploads_enabled' => (bool) env('HOSTED_DEMO_UPLOADS_ENABLED', false),
    'market_feeds_enabled' => (bool) env('HOSTED_DEMO_MARKET_FEEDS_ENABLED', false),
    'ai_enabled' => (bool) env('HOSTED_DEMO_AI_ENABLED', false),
];
