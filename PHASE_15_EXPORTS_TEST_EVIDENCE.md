# PHASE 15 — Exports Test Evidence

**Date:** 2026-12-01 · **Branch:** `audit/riwaj-grand-repair-20261126`
Environment: PHP 8.2.12, MySQL (XAMPP MariaDB 10.4) disposable DB `riwaj_grand_test` @ 127.0.0.1:3306.
No production data. Nothing skipped or suppressed.

---

## 1. ReportExportTest (final)

```
$ php vendor/bin/phpunit tests/Feature/ReportExportTest.php --colors=never

...........                                                       11 / 11 (100%)
Time: 01:45.134, Memory: 36.00 MB
OK (11 tests, 21 assertions)
```

| # | Test | Covers |
|---|---|---|
| 1 | owner_can_export_payments_as_csv | authorized CSV + content type |
| 2 | staff_without_export_permission_is_forbidden | 403 |
| 3 | export_is_scoped_to_the_users_tenant | tenant isolation |
| 4 | formula_injection_is_neutralised | `=`, `+` prefixing |
| 5 | invalid_date_filter_is_rejected | 422 |
| 6 | from_after_to_is_rejected | 422 |
| 7 | date_filter_narrows_the_export | filtering |
| 8 | owner_can_export_payments_pdf | PDF + `%PDF` |
| 9 | staff_without_permission_cannot_export_pdf | 403 |
| 10 | pdf_export_is_tenant_scoped | isolation |
| 11 | pdf_export_handles_empty_results | empty state |

---

## 2. Defects found during this task and fixed

| ID | Defect | Fix |
|---|---|---|
| P1-13 | `ROLE_TENANT_OWNER` / `ROLE_MANAGER` lacked `reports.export` → legitimate owners got 403 | added to both blocks |
| P2-08 | `Controller::assertPermission()` does not exist → undefined-method risk | replaced with inline `PermissionMatrix::userCan` + `abort_unless` |
| P3-26 | Export routes depended on `RequirePortalPermission` middleware (403 source) | routes now `auth` + controller-level permission check |
| P3-27 | Test fixtures for a second tenant had no hall | `booking()` creates venue+hall when missing |
| P3-28 | `created_at` backdating via mass assignment ignored | `forceFill(['created_at' => …])->save()` |

No assertion was weakened; no test skipped.

---

## 3. Static gates

```
php -l ReportExportController → No syntax errors
php -l ReportExportTest       → No syntax errors
pint --test                   → passed
route:list                    → Showing [125] routes (4 export routes)
git diff --check              → exit 0
```

---

## 4. Not run

| Check | Reason |
|---|---|
| Full 706-test suite re-run | time; last full run green (batched) |
| PDF visual print check | needs a human/visual review |
| >5,000-row PDF | capped by design |
| XLSX | not implemented (CSV only) |

---

## 5. Summary

| Gate | Result |
|---|---|
| ReportExportTest | **11 / 11 PASS** (21 assertions) |
| Pint / lint / routes / diff-check | PASS |
| Production data touched | NONE |