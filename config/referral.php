<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Referral rewards — DISABLED BY DEFAULT
    |--------------------------------------------------------------------------
    |
    | Rewards move REAL money through the same ledger used by commissions and
    | payouts (vendor_wallets + wallet_transactions). Nothing is credited until
    | an owner explicitly sets rewards_enabled = true AND a positive
    | reward_amount. With the switch off, referrals behave exactly as before:
    | attribution + reporting only — no wallet credit, no ledger row, no reward
    | record, and no extra audit entries.
    |
    | Every reward field is env-backed so production can opt in without a code
    | change. ReferralRewardService validates all values at runtime; unsupported
    | or missing values fail closed (no reward is issued).
    |
    */

    // Master kill switch. Default false keeps the feature completely inert.
    // Env: REFERRAL_REWARDS_ENABLED=true
    'rewards_enabled' => env('REFERRAL_REWARDS_ENABLED', false),

    // Kept from the original "owner policy required" wording. A valid policy
    // now means: enabled + positive amount + supported type/eligibility. This
    // flag itself is informational; the runtime checks are authoritative.
    'reward_policy_required' => true,

    // Payout model. Only FIXED is implemented. Any other value (e.g. a
    // half-configured PERCENT scheme) fails closed. Env: REFERRAL_REWARD_TYPE
    'reward_type' => env('REFERRAL_REWARD_TYPE', 'FIXED'),

    // Fixed amount credited per eligible conversion. MUST be > 0 to pay
    // anything; the safe default of 0 guarantees that enabling alone pays
    // nothing. Env: REFERRAL_REWARD_AMOUNT=500
    'reward_amount' => env('REFERRAL_REWARD_AMOUNT', 0),

    // Eligibility rule, evaluated at issuance time. Supported values:
    //   QUALIFIED               — reward on admin qualification (default).
    //   FIRST_COMPLETED_BOOKING — also require the referred customer to have a
    //                             COMPLETED or fully PAID service booking.
    // The trigger stays admin qualification of the conversion.
    // Env: REFERRAL_REWARD_ELIGIBILITY=FIRST_COMPLETED_BOOKING
    'reward_eligibility' => env('REFERRAL_REWARD_ELIGIBILITY', 'QUALIFIED'),

    // Maximum number of rewarded conversions per referring customer (0 = no
    // cap). The safe default of 1 limits the blast radius if the switch is
    // flipped without further tuning. Env: REFERRAL_REWARD_CAP_PER_CUSTOMER=5
    'reward_cap_per_customer' => env('REFERRAL_REWARD_CAP_PER_CUSTOMER', 1),

    // Conversions older than this many days are no longer rewardable.
    // 0 = no expiry window. Env: REFERRAL_REWARD_EXPIRY_DAYS=90
    'reward_expiry_days' => env('REFERRAL_REWARD_EXPIRY_DAYS', 365),

    // Ledger source written to wallet_transactions.source for reward credits.
    // Must be a value listed in WalletTransaction::SOURCES, otherwise the
    // reward fails closed. Env: REFERRAL_REWARD_LEDGER_SOURCE=REFERRAL_REWARD
    'reward_ledger_source' => env('REFERRAL_REWARD_LEDGER_SOURCE', 'REFERRAL_REWARD'),

    // Null means referral codes do not automatically expire. An administrator
    // can set per-referral expiry; explicit expiry is always enforced.
    'code_expiration_days' => env('REFERRAL_CODE_EXPIRATION_DAYS'),

    'first_touch' => true,
    'last_touch' => true,
];
