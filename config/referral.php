<?php

return [
    // Owner policy required before any rewards are implemented. Referrals in
    // this release provide attribution + reporting only.
    'rewards_enabled' => env('REFERRAL_REWARDS_ENABLED', false),
    'reward_policy_required' => true,

    // Null means referral codes do not automatically expire. An administrator
    // can set per-referral expiry; explicit expiry is always enforced.
    'code_expiration_days' => env('REFERRAL_CODE_EXPIRATION_DAYS'),

    'first_touch' => true,
    'last_touch' => true,
];
