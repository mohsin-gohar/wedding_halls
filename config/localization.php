<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Localization defaults
    |--------------------------------------------------------------------------
    |
    | Riwaj Grand launched from Pakistan, but nothing here should force
    | Pakistan-only assumptions into workflows. Every value is overridable
    | per deployment, and tenants already store their own currency.
    |
    */

    'default_country' => env('APP_COUNTRY', 'PK'),
    'default_currency' => env('APP_CURRENCY', 'PKR'),
    'default_locale' => env('APP_LOCALE', 'en'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'supported_locales' => ['en', 'ur'],

    'supported_currencies' => ['PKR', 'USD', 'AED', 'GBP', 'EUR', 'SAR', 'INR', 'BDT', 'CAD', 'AUD'],

    /*
    | Country profiles are data only. Add a profile before enabling a new
    | country in operations; do not infer tax, legal or payment rules from it.
    */
    'countries' => [
        'PK' => ['name' => 'Pakistan', 'currency' => 'PKR', 'timezone' => 'Asia/Karachi', 'phone_code' => '+92', 'locale' => 'en'],
        'AE' => ['name' => 'United Arab Emirates', 'currency' => 'AED', 'timezone' => 'Asia/Dubai', 'phone_code' => '+971', 'locale' => 'en'],
        'SA' => ['name' => 'Saudi Arabia', 'currency' => 'SAR', 'timezone' => 'Asia/Riyadh', 'phone_code' => '+966', 'locale' => 'en'],
        'GB' => ['name' => 'United Kingdom', 'currency' => 'GBP', 'timezone' => 'Europe/London', 'phone_code' => '+44', 'locale' => 'en'],
        'US' => ['name' => 'United States', 'currency' => 'USD', 'timezone' => 'America/New_York', 'phone_code' => '+1', 'locale' => 'en'],
        'CA' => ['name' => 'Canada', 'currency' => 'CAD', 'timezone' => 'America/Toronto', 'phone_code' => '+1', 'locale' => 'en'],
        'IN' => ['name' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'phone_code' => '+91', 'locale' => 'en'],
        'BD' => ['name' => 'Bangladesh', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'phone_code' => '+880', 'locale' => 'en'],
        'AU' => ['name' => 'Australia', 'currency' => 'AUD', 'timezone' => 'Australia/Sydney', 'phone_code' => '+61', 'locale' => 'en'],
    ],

    /*
    | Worldwide free-launch policy flag. Billing itself is controlled by
    | platform.billing_enabled (BILLING_ENABLED=false at launch).
    */
    'free_launch' => env('FREE_LAUNCH', true),
];
