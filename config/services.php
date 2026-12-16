<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'supabase' => [
        'url' => env('SUPABASE_URL'),
        'storage_bucket' => env('SUPABASE_STORAGE_BUCKET'),
        'storage_private_bucket' => (bool) env('SUPABASE_STORAGE_PRIVATE_BUCKET', false),
        'service_role_key' => env('SUPABASE_SERVICE_ROLE_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'coingecko' => [
        'demo_key' => env('COINGECKO_DEMO_API_KEY'),
    ],

    'gold_api' => [
        'key' => env('GOLD_API_KEY'),
    ],

    'finnhub' => [
        'key' => env('FINNHUB_API_KEY'),
    ],

    'twelve_data' => [
        'key' => env('TWELVE_DATA_API_KEY'),
    ],

    'alpha_vantage' => [
        'key' => env('ALPHA_VANTAGE_API_KEY'),
    ],

    'data_gov_in' => [
        'key' => env('DATA_GOV_IN_API_KEY'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
    ],

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL'),
    ],

];
