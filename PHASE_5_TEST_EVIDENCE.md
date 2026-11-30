# PHASE 5 — Test Evidence

Environment: PHP 8.2.12, disposable `riwaj_grand_test` @ `127.0.0.1:3306`.
Nothing skipped or weakened.

---

## 1. New Phase 5 suite

```
$ php vendor/bin/phpunit tests/Feature/FinanceIntegrityPhase5Test.php

........                                                            8 / 8 (100%)
Time: 02:39.960, Memory: 24.00 MB
OK (8 tests, 23 assertions)
```

| Test | Finding |
|---|---|
| `test_public_services_page_does_not_claim_zero_commission` | F16 |
| `test_cash_payment_cannot_exceed_outstanding_balance` | ledger |
| `test_refund_cannot_exceed_cash_actually_received` | ledger |
| `test_partial_refund_reduces_the_balance_and_is_audited` | ledger + audit |
| `test_payment_summary_is_scoped_to_the_requested_tenant` | **P1-04** (monthly+weekly+daily) |
| `test_negative_amounts_are_rejected` | validation |
| `test_only_cash_is_accepted_for_new_financial_writes` | cash-only |
| `test_payments_table_rejects_non_cash_methods` | DB CHECK |

---

## 2. Regression suites

```
$ php artisan test tests/Feature/FinanceIntegrityPhase5Test.php \
                 tests/Feature/CashOnlyPaymentTest.php \
                 tests/Feature/PaymentIdempotencyConflictTest.php
......................                                              22 / 22 (100%)
OK (22 tests, 103 assertions)

$ php artisan test tests/Feature/StrictCashOnlyEnforcementTest.php
.....                                                               5 / 5 (100%)
OK (5 tests, 49 assertions)
```

---

## 3. Evidence captured during diagnosis (P1-04)

```
DEBUG agg={"net_total":"2120000.00","total_count":5}
svc={"total_amount":0,"cash_inflow":0,"total_count":0,...}
SQL ... created_at between ? and ?
B=["01a22b1a-...","2026-11-30T18:59:59.999999Z","2026-11-30T18:59:59.999999Z"]
```

Both bounds identical → 0 rows. After the `copy()` fix the same scenario returns
`total_amount >= 20000` for DAILY, WEEKLY and MONTHLY.

---

## 4. Static gates

```
$ php -l app/Services/PaymentService.php              → No syntax errors
$ php -l tests/Feature/FinanceIntegrityPhase5Test.php → No syntax errors
$ php vendor/bin/pint --test                          → passed
```

---

## 5. Summary

| Gate | Result |
|---|---|
| Phase 5 new tests | **8 / 8 PASS** (23 assertions) |
| Finance + cash-only combined | **22 / 22 PASS** (103 assertions) |
| Strict cash-only | **5 / 5 PASS** (49 assertions) |
| Pint | PASS |
| Production data touched | NONE |