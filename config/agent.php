<?php

return [
    'name' => env('PUBLIC_BUSINESS_NAME', 'Riwaj Grand'),
    'description' => env(
        'PUBLIC_BUSINESS_DESCRIPTION',
        'Pakistan-focused wedding venue marketplace and venue-management platform for discovering wedding banquets, marquees, vendors, packages, and event services.'
    ),
    'email' => env('PUBLIC_BUSINESS_EMAIL', 'inquiries@riwajgrand.com'),
    'telephone' => env('PUBLIC_BUSINESS_PHONE', '+92 42 35789000'),
    'address' => [
        'streetAddress' => env('PUBLIC_BUSINESS_STREET', 'Plot 42, Main Boulevard, Gulberg III'),
        'addressLocality' => env('PUBLIC_BUSINESS_CITY', 'Lahore'),
        'addressRegion' => env('PUBLIC_BUSINESS_REGION', 'Punjab'),
        'postalCode' => env('PUBLIC_BUSINESS_POSTAL_CODE', ''),
        'addressCountry' => env('PUBLIC_BUSINESS_COUNTRY', 'PK'),
    ],
    // Comma-separated official social or directory profile URLs.
    // Keep empty until the owner supplies verified profiles; never guess.
    'same_as' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('PUBLIC_BUSINESS_SAME_AS', ''))
    ))),
    'mcp_allowed_origins' => array_values(array_filter(array_map(
        static fn (string $origin): string => rtrim(trim($origin), '/'),
        explode(',', (string) env('MCP_ALLOWED_ORIGINS', ''))
    ))),
];
