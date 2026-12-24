<?php

return [
    // This account must have grants ONLY on the pre-provisioned empty drill DB.
    // Never fall back to the application/production database credentials.
    'host' => env('RIWAJ_DR_DB_HOST'),
    'port' => (int) env('RIWAJ_DR_DB_PORT', 3306),
    'database' => env('RIWAJ_DR_DB_DATABASE'),
    'username' => env('RIWAJ_DR_DB_USERNAME'),
    'password' => env('RIWAJ_DR_DB_PASSWORD'),
];
