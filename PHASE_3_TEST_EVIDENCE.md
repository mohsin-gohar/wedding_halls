# PHASE 3 — Test Evidence

Environment: PHP 8.2.12, disposable `riwaj_grand_test` @ `127.0.0.1:3306` (76 migrations).
Nothing skipped or weakened.

---

## 1. New Phase 3 suite

```
$ php vendor/bin/phpunit tests/Feature/DatabaseIntegrityPhase3Test.php

.......                                                             7 / 7 (100%)
Time: 01:38.043, Memory: 24.00 MB
OK (7 tests, 25 assertions)
```

| Test | Finding |
|---|---|
| `test_utility_backfill_resolves_dates_safely` | F1 (string / null / empty / garbage) |
| `test_booking_references_are_unique_and_well_formed` | F7 (200 samples) |
| `test_service_booking_references_are_unique` | F7 (200 samples) |
| `test_financial_foreign_keys_are_enforced_as_restrict` | F20 |
| `test_analytics_seeder_refuses_to_run_in_production` | F22 |
| `test_no_pending_migrations_remain` | migration sanity |
| `test_core_financial_tables_exist_with_expected_columns` | schema sanity |

---

## 2. Regression suites

```
$ php vendor/bin/phpunit tests/Feature/BookingConcurrencyTest.php \
                          tests/Feature/ErpIntegrityHardeningRegressionTest.php

........................                                          24 / 24 (100%)
Time: 01:46.294, Memory: 28.00 MB
OK (24 tests, 77 assertions)
```

---

## 3. Static gates

```
$ php -l database/migrations/2026_12_22_000003_backfill_utility_expense_links.php → No syntax errors
$ php -l database/migrations/2026_12_23_000001_harden_financial_foreign_keys...php → No syntax errors
$ php -l app/Models/Booking.php                                                     → No syntax errors
$ php -l database/seeders/AnalyticsDataSeeder.php                                   → No syntax errors
$ php vendor/bin/pint --test                                                        → passed
```

---

## 4. Migration run evidence

```
$ php artisan migrate:fresh --force   → 76 migrations applied, no errors
$ php artisan migrate:status          → no pending migrations (asserted in test)
```

The FK assertion queries `information_schema.REFERENTIAL_CONSTRAINTS` and requires
`DELETE_RULE = RESTRICT` for `payments_booking_id_foreign`, `payments_tenant_id_foreign`,
`service_payments_service_booking_id_foreign`, `expenses_tenant_id_foreign`.

---

## 5. Summary

| Gate | Result |
|---|---|
| Phase 3 new tests | **7 / 7 PASS** (25 assertions) |
| Concurrency + ERP integrity | **24 / 24 PASS** (77 assertions) |
| PHP lint | PASS |
| Pint | PASS |
| Migrations | 76 applied, 0 pending |
| Production data touched | NONE |
| Destructive migration run | NONE (disposable DB only) |