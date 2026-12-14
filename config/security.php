<?php

return [
    /*
    |--------------------------------------------------------------------------
    | HTTP Security Headers & Content Security Policy
    |--------------------------------------------------------------------------
    */
    'csp_enabled' => (bool) env('SECURITY_CSP_ENABLED', true),
    'csp_report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', false),
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
];
