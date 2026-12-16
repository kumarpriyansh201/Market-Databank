<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default AI Provider & Global Kill-Switch
    |--------------------------------------------------------------------------
    */
    'enabled' => (bool) env('AI_ENABLED', env('APP_ENV', 'local') !== 'production')
        && (!(bool) env('HOSTED_DEMO_MODE', false)
            || ((bool) env('HOSTED_DEMO_AI_ENABLED', false) && (bool) env('HOSTED_DEMO_AI_ADULTS_ONLY', false))),
    'default_provider' => env('AI_PROVIDER', 'gemini'),

    /*
    |--------------------------------------------------------------------------
    | Security, Context, Retention & Cost Limits
    |--------------------------------------------------------------------------
    */
    'max_input_length' => (int) env('AI_MAX_INPUT_LENGTH', 1500),
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 800),
    'context_message_limit' => (int) env('AI_CONTEXT_MESSAGE_LIMIT', 12),
    'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 5),
    'daily_user_quota' => (int) env('AI_DAILY_USER_QUOTA', 20),
    'global_rate_limit_per_minute' => (int) env('AI_GLOBAL_RATE_LIMIT_PER_MINUTE', 30),
    'global_daily_quota' => (int) env('AI_GLOBAL_DAILY_QUOTA', 100),
    'hosted_data_tier' => env('GEMINI_DATA_TIER', 'unpaid'),
    'max_tool_iterations' => 4,
    'retention_days' => (int) env('AI_RETENTION_DAYS', 90),
    'http_timeout_seconds' => (int) env('AI_HTTP_TIMEOUT', 30),
    'retry_attempts' => 1,

    /*
    |--------------------------------------------------------------------------
    | AI Provider Matrix (Secrets strictly via config/services.php)
    |--------------------------------------------------------------------------
    */
    'providers' => [
        'gemini' => [
            'name' => 'Google Gemini API',
            'driver' => 'gemini',
            'requires_key' => true,
            'key_env' => 'GEMINI_API_KEY',
            'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'context_window' => 1048576,
            'supports_tools' => true,
            'supports_structured_output' => true,
            'free_tier_summary' => 'Google AI Studio free tier (~10 RPM / ~500 RPD class limits, dynamic per project); billing-linked tier excludes training.',
            'privacy_summary' => 'Unpaid non-EEA free tier inputs may be used for Google product improvement; EEA/UK/CH and billing-linked projects prohibit training.',
            'registration_url' => 'https://aistudio.google.com/apikey',
        ],
        'openai' => [
            'name' => 'OpenAI API',
            'driver' => 'openai_compatible',
            'requires_key' => true,
            'key_env' => 'OPENAI_API_KEY',
            'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'base_url' => 'https://api.openai.com/v1',
            'context_window' => 128000,
            'supports_tools' => true,
            'supports_structured_output' => true,
            'free_tier_summary' => 'Requires separate prepaid OpenAI API credits (ChatGPT Plus subscription does NOT include API credits).',
            'privacy_summary' => 'Paid API inputs are not used to train OpenAI models; 30-day abuse-monitoring retention default.',
            'registration_url' => 'https://platform.openai.com/api-keys',
        ],
        'groq' => [
            'name' => 'Groq Cloud (OpenAI-Compatible)',
            'driver' => 'openai_compatible',
            'requires_key' => true,
            'key_env' => 'GROQ_API_KEY',
            'model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
            'base_url' => 'https://api.groq.com/openai/v1',
            'context_window' => 128000,
            'supports_tools' => true,
            'supports_structured_output' => true,
            'free_tier_summary' => 'Free developer tier (~30 RPM, ~1,000 RPD, strict TPM cap around 6k–12k TPM).',
            'privacy_summary' => 'Cloud processed with short-term safety/abuse retention; do not send sensitive credentials or private PII.',
            'registration_url' => 'https://console.groq.com/keys',
        ],
        'ollama' => [
            'name' => 'Ollama (Local Self-Hosted)',
            'driver' => 'ollama',
            'requires_key' => false,
            'key_env' => 'OLLAMA_BASE_URL',
            'model' => env('OLLAMA_MODEL', 'llama3.2'),
            'base_url' => env('OLLAMA_BASE_URL', ''),
            'context_window' => 32768,
            'supports_tools' => true,
            'supports_structured_output' => true,
            'free_tier_summary' => '100% local execution; zero API fees or external rate limits (requires local Ollama server & OLLAMA_BASE_URL set).',
            'privacy_summary' => 'All prompts and retrieved datasets remain strictly on the local host.',
            'registration_url' => 'https://ollama.com/download',
        ],
    ],
];
