<?php

return [
    'enabled' => (bool) env('HOSTED_DEMO_MODE', false),
    'email_enabled' => (bool) env('HOSTED_DEMO_EMAIL_ENABLED', false)
        && env('MAIL_MAILER') === 'resend'
        && filled(env('RESEND_API_KEY'))
        && filled(env('MAIL_FROM_ADDRESS')),
    'scheduling_enabled' => (bool) env('HOSTED_DEMO_SCHEDULING_ENABLED', false),
    'uploads_enabled' => (bool) env('HOSTED_DEMO_UPLOADS_ENABLED', false)
        && filled(env('SUPABASE_URL'))
        && filled(env('SUPABASE_STORAGE_BUCKET'))
        && filled(env('SUPABASE_SERVICE_ROLE_KEY'))
        && (bool) env('SUPABASE_STORAGE_PRIVATE_BUCKET', false),
    // Avatar/profile uploads remain off until they have a dedicated private
    // storage and authorized-delivery path (the legacy public disk is ephemeral).
    'profile_uploads_enabled' => (bool) env('HOSTED_DEMO_PROFILE_UPLOADS_ENABLED', false)
        && !(bool) env('HOSTED_DEMO_MODE', false),
    'market_feeds_enabled' => (bool) env('HOSTED_DEMO_MARKET_FEEDS_ENABLED', false),
    'ai_enabled' => (bool) env('HOSTED_DEMO_AI_ENABLED', false),
    // Hosted providers are individually denied by default even when the global
    // market-feed master switch is enabled.
    'providers' => [
        'gold_api' => (bool) env('HOSTED_DEMO_PROVIDER_GOLD_API_ENABLED', false),
        'ecb_reference' => (bool) env('HOSTED_DEMO_PROVIDER_ECB_ENABLED', false),
        'frankfurter' => (bool) env('HOSTED_DEMO_PROVIDER_FRANKFURTER_ENABLED', false),
        'data_gov_in' => (bool) env('HOSTED_DEMO_PROVIDER_AGMARKNET_ENABLED', false),
        'coingecko' => (bool) env('HOSTED_DEMO_PROVIDER_COINGECKO_ENABLED', false),
        'binance_public' => (bool) env('HOSTED_DEMO_PROVIDER_BINANCE_ENABLED', false),
        'finnhub' => (bool) env('HOSTED_DEMO_PROVIDER_FINNHUB_ENABLED', false),
        'twelve_data' => (bool) env('HOSTED_DEMO_PROVIDER_TWELVE_DATA_ENABLED', false),
        'alpha_vantage' => (bool) env('HOSTED_DEMO_PROVIDER_ALPHA_VANTAGE_ENABLED', false),
        'rss_news' => (bool) env('HOSTED_DEMO_PROVIDER_RSS_NEWS_ENABLED', false),
    ],
];
