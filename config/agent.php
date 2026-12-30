<?php

return [
    'name' => env('PUBLIC_BUSINESS_NAME', 'Riwaj Grand'),
    'description' => env(
        'PUBLIC_BUSINESS_DESCRIPTION',
        'Pakistan-focused wedding venue marketplace and venue-management platform for discovering wedding banquets, marquees, vendors, packages, and event services.'
    ),
    // Enable only after the owner verifies these public business contacts.
    'contact_verified' => env('PUBLIC_BUSINESS_CONTACT_VERIFIED', false),
    'email' => env('PUBLIC_BUSINESS_EMAIL'),
    'telephone' => env('PUBLIC_BUSINESS_PHONE'),
    'address' => [
        'streetAddress' => env('PUBLIC_BUSINESS_STREET'),
        'addressLocality' => env('PUBLIC_BUSINESS_CITY'),
        'addressRegion' => env('PUBLIC_BUSINESS_REGION'),
        'postalCode' => env('PUBLIC_BUSINESS_POSTAL_CODE', ''),
        'addressCountry' => env('PUBLIC_BUSINESS_COUNTRY'),
    ],
    // Comma-separated official social or directory profile URLs.
    // Keep empty until the owner supplies verified profiles; never guess.
    'same_as' => array_values(array_unique(array_filter(
        array_map('trim', explode(',', (string) env('PUBLIC_BUSINESS_SAME_AS', ''))),
        static function (string $url): bool {
            if (filter_var($url, FILTER_VALIDATE_URL) === false) {
                return false;
            }
            $parts = parse_url($url);

            return is_array($parts)
                && ($parts['scheme'] ?? null) === 'https'
                && ! empty($parts['host'])
                && ! isset($parts['user'])
                && ! isset($parts['pass']);
        }
    ))),
    'mcp_allowed_origins' => array_values(array_filter(array_map(
        static fn (string $origin): string => rtrim(trim($origin), '/'),
        explode(',', (string) env('MCP_ALLOWED_ORIGINS', ''))
    ))),
];
