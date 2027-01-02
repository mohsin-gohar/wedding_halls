<?php

// Explicitly disabled; no production env variable or live endpoint exists.
// Only test harnesses can opt into this experimental read-only decision.
return [
    'principal_enabled' => false,
    'principal_origin' => null,
    'principal_signing_key' => null,
];
