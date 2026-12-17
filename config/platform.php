<?php

return [

    // --------------------------------------------------------------------
    // SaaS billing surfaces (plan pricing cards, subscription approvals).
    // Disabled during the launch promotion: hall owners use the entire
    // platform free for the first month so the marketplace fills with
    // halls before paid plans are introduced again.
    // --------------------------------------------------------------------
    'billing_enabled' => env('BILLING_ENABLED', false),

    // --------------------------------------------------------------------
    // Kitchen / KOT module (Chef KOT board, kitchen KPI card, KOT doc
    // links). Wedding-hall onboarding does not require the catering
    // engine on day one — flip the env toggle to surface it again.
    // --------------------------------------------------------------------
    'kitchen_module_enabled' => env('KITCHEN_MODULE_ENABLED', false),

    // --------------------------------------------------------------------
    // Complimentary access window granted to every newly onboarded hall
    // (self-registered or provisioned by the platform).
    // --------------------------------------------------------------------
    'free_access_days' => (int) env('FREE_ACCESS_DAYS', 30),

    // --------------------------------------------------------------------
    // Default state for vendor self-registration when no administrative
    // override has been cached by the Super Admin console.
    // --------------------------------------------------------------------
    'vendor_registration_open' => env('VENDOR_REGISTRATION_OPEN', true),

    // --------------------------------------------------------------------
    // White-label vendor websites.
    //
    // Each vendor may publish its own branded microsite on a subdomain of
    // the platform root domain (e.g. nawabcaterers.riwajgrand.com/site).
    // Set WHITE_LABEL_ENABLED=false to serve the standard platform branding
    // everywhere.
    // --------------------------------------------------------------------
    'white_label_enabled' => env('WHITE_LABEL_ENABLED', true),

    'root_domain' => env('ROOT_DOMAIN', 'riwajgrand.com'),

    // --------------------------------------------------------------------
    // Hall commission withholding / payout policy.
    //
    // SAFETY: everything here is DISABLED and zero-valued by default. No
    // payout or wallet balance changes until an owner explicitly opts in via
    // COMMISSION_WITHHOLDING_ENABLED=true and sets a rate. The existing
    // commission rate (platform_settings / CommissionRateService) and the
    // settlement flow are untouched by these switches.
    //
    // Semantics once enabled:
    //   - withholding_rate_percent: percent of a processed payout held back
    //     (clamped to 0..100; integer basis-point math, no float drift).
    //   - withholding_cap_amount:   maximum withheld per payout. 0 = no cap.
    //   - minimum_payout_threshold: payouts below this amount are paid in
    //     full (no hold) to avoid holding trivial amounts.
    //   - hold_period_days:         days the hold is retained before it can
    //     be released back to the vendor wallet (0 = immediately releasable).
    //
    // Holds and releases are recorded in the existing wallet ledger and are
    // idempotent per payout (see CommissionWithholdingService).
    // --------------------------------------------------------------------
    'commission' => [
        'withholding_enabled' => env('COMMISSION_WITHHOLDING_ENABLED', false),

        'withholding_rate_percent' => (float) env('COMMISSION_WITHHOLDING_RATE_PERCENT', 0),

        'withholding_cap_amount' => (float) env('COMMISSION_WITHHOLDING_CAP_AMOUNT', 0),

        'minimum_payout_threshold' => (float) env('COMMISSION_WITHHOLDING_MIN_PAYOUT_THRESHOLD', 0),

        'hold_period_days' => (int) env('COMMISSION_WITHHOLDING_HOLD_DAYS', 0),
    ],

];
