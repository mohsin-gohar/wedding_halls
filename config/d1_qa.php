<?php

// Explicitly disabled; no production env variable or live endpoint exists.
// Only test harnesses can opt into this experimental QA paths.
return [
    'principal_enabled' => false,
    'principal_origin' => null,
    'principal_signing_key' => null,
    'public_venues_enabled' => false,
    'public_venues_origin' => null,
    'public_venues_signing_key' => null,
    'listing_inquiry_enabled' => false,
    'listing_inquiry_origin' => null,
    'listing_inquiry_signing_key' => null,
    'listing_inquiry_scope_key' => null,
];
