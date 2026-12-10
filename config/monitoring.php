<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Error monitoring webhook
    |--------------------------------------------------------------------------
    |
    | A dependency-free alternative to Sentry/Bugsnag. When enabled, unhandled
    | 5xx exceptions are POSTed as JSON to the configured webhook (Slack,
    | Discord, Teams, PagerDuty proxy, or an internal collector). Client errors
    | such as 404/403/422 are never reported.
    |
    */

    'enabled' => filter_var(env('MONITORING_ENABLED', false), FILTER_VALIDATE_BOOL),

    'webhook_url' => env('MONITORING_WEBHOOK_URL'),

    // Optional HMAC-SHA256 secret. When set, requests carry an
    // X-Riwaj-Signature header so the receiver can verify authenticity.
    'webhook_secret' => env('MONITORING_WEBHOOK_SECRET'),

    'timeout' => (int) env('MONITORING_TIMEOUT', 3),

    'release' => env('APP_RELEASE', 'unknown'),

    // Prefix for the JSON payload; useful when a single webhook receives
    // events from multiple applications.
    'service' => env('MONITORING_SERVICE', 'riwaj-grand'),
];
