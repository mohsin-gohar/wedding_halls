<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Subscription proration (strictly opt-in)
    |--------------------------------------------------------------------------
    | The legacy cash-verified plan-change flow defers activation to the end
    | of the paid period, so there is no overlapping time to credit and no
    | money is ever invented. This feature is DISABLED BY DEFAULT. Until an
    | owner explicitly enables it and configures the policy below, the
    | proration service returns a zero credit, writes no ledger row and does
    | not alter any charge, plan or expiry date.
    |--------------------------------------------------------------------------
    */
    'proration' => [

        // Master switch. false = exact legacy behaviour, no credit computed,
        // persisted or applied anywhere in the application.
        'enabled' => env('SUBSCRIPTION_PRORATION_ENABLED', false),

        // Decimal places (in major currency units) used to round a computed
        // credit. 2 = minor units / PKR cents, 1 = tens of cents, 0 = whole
        // rupees. Values outside 0..2 are clamped to that range.
        'credit_rounding' => (int) env('SUBSCRIPTION_PRORATION_CREDIT_ROUNDING', 2),

        // Floor on the net amount due after a credit. A credit is capped so
        // the net never falls below this value (major currency units).
        // This can never increase the amount charged. 0.00 = no floor.
        'minimum_charge' => (float) env('SUBSCRIPTION_PRORATION_MINIMUM_CHARGE', 0),
    ],
];
