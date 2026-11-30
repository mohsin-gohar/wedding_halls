# PHASE 6 — Test Evidence

Environment: PHP 8.2.12, disposable `riwaj_grand_test` @ `127.0.0.1:3306`.
Nothing skipped or weakened.

---

## 1. New Phase 6 suite

```
$ php vendor/bin/phpunit tests/Feature/OperationsIntegrityPhase6Test.php

........                                                            8 / 8 (100%)
Time: 01:30.403, Memory: 26.00 MB
OK (8 tests, 16 assertions)
```

| Test | Finding |
|---|---|
| `test_owner_can_create_a_package_with_menu_items` | package CRUD |
| `test_package_attached_to_an_active_booking_cannot_be_deleted` | delete guard |
| `test_platform_admin_without_tenant_selection_cannot_mutate_packages` | tenant context |
| `test_inventory_item_with_remaining_stock_cannot_be_archived` | archive guard |
| `test_zero_stock_item_can_be_archived_and_restored` | restore path |
| `test_payroll_net_calculation_uses_paisa_precision` | payroll maths |
| `test_payroll_net_rejects_negative_or_non_finite_values` | payroll validation |
| `test_payroll_net_is_never_negative` | payroll floor |

---

## 2. Regression suites

```
$ php vendor/bin/phpunit tests/Feature/ErpStaffPayrollAndInventoryTest.php \
                          tests/Feature/AttendanceCoreRulesTest.php

....................                                                20 / 20 (100%)
Time: 02:35.776, Memory: 28.00 MB
OK (20 tests, 103 assertions)
```

---

## 3. Static gates

```
$ php -l app/Livewire/PackageManager.php              → No syntax errors
$ php -l tests/Feature/OperationsIntegrityPhase6Test.php → No syntax errors
$ php vendor/bin/pint --test                          → passed
```

---

## 4. Summary

| Gate | Result |
|---|---|
| Phase 6 new tests | **8 / 8 PASS** (16 assertions) |
| ERP + attendance | **20 / 20 PASS** (103 assertions) |
| PHP lint | PASS |
| Pint | PASS |
| Production data touched | NONE |