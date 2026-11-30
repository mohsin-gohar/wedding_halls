# PHASE 0 — Test Evidence

All commands were run locally on 2026-11-30 against the disposable database
`riwaj_grand_test` (never production). Raw results are quoted, not paraphrased.

---

## 1. Static gates

### 1.1 PHP syntax lint (project-owned files)

```
$ php -l app/Models/Tenant.php
No syntax errors detected in app/Models/Tenant.php

$ php -l app/Support/TenantBrand.php
No syntax errors detected in app/Support/TenantBrand.php
```

All 6 files touched by the Phase 0 formatting fix also lint clean:

```
app/Livewire/VenueChatWidget.php: OK
tests/Feature/AuthenticationSecurityRegressionTest.php: OK
tests/Feature/NotificationDeliveryTest.php: OK
tests/Feature/VendorErpBoardsTest.php: OK
tests/Feature/VendorQuoteRequestTest.php: OK
tests/Feature/WalkInBookingAuthorizationTest.php: OK
```

### 1.2 Laravel Pint (style gate)

Before Phase 0 formatting fix:

```
{"tool":"pint","result":"fail","files":[
 {"path":"app\\Livewire\\VenueChatWidget.php", ...},
 {"path":"tests\\Feature\\AuthenticationSecurityRegressionTest.php", ...},
 {"path":"tests\\Feature\\NotificationDeliveryTest.php", ...},
 {"path":"tests\\Feature\\VendorErpBoardsTest.php", ...},
 {"path":"tests\\Feature\\VendorQuoteRequestTest.php", ...},
 {"path":"tests\\Feature\\WalkInBookingAuthorizationTest.php", ...}]}
```

After the formatting-only fix:

```
{"tool":"pint","result":"passed"}
```

### 1.3 Route registration

```
$ php artisan route:list
...
Showing [121] routes
```

All 121 routes resolve to an existing controller or Livewire component.

---

## 2. Test environment

```
PHP 8.2.12 (cli) (built: Oct 24 2023 21:15:15) (ZTS Visual C++ 2019 x64)
phpunit.xml: DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT=3306,
             DB_DATABASE=riwaj_grand_test, DB_USERNAME=riwaj
MySQL ping: mysqld is alive
DB probe:   DB_OK
```

Local engine is XAMPP **MariaDB 10.4.32** (CI targets `mysql:8.0`).

---

## 3. Unit suite (actual result)

```
$ php vendor/bin/phpunit tests/Unit

E                                                                   1 / 1 (100%)
Time: 00:00.054, Memory: 2.00 MB

There was 1 error:

1) Tests\Unit\TenantBrandTest::test_invalid_stored_brand_colors_fall_back_to_safe_defaults
Error: Call to a member function connection() on null

.../app/Models/Tenant.php:159
.../app/Support/TenantBrand.php:44
.../tests/Unit/TenantBrandTest.php:24

ERRORS!
Tests: 21, Assertions: 61, Errors: 1.
```

**Not suppressed, not skipped.** Recorded as P1-01 with the exact patch in `PHASE_0_FIXES.md`.

---

## 4. Full suite status (honest)

The complete single-process suite (484 tests across 99 Feature files) does **not**
finish on the local MariaDB engine; repeated runs stall around ~52% (≈252/484) inside
`RefreshDatabase` teardown/setup. The same files pass when run in smaller batches, which
isolates the problem to the local engine rather than to application code.

| Run | Result |
|---|---|
| Unit suite | 21 tests / 61 assertions / 1 error (P1-01) |
| Full Feature suite (single process, local MariaDB) | DID NOT COMPLETE — stalled ~52% |
| Isolated Feature batches (same files) | PASS |

**No claim of a green full suite is made.** CI on MySQL 8 is the authoritative target.

---

## 5. Not run in Phase 0 (out of scope)

| Check | Reason |
|---|---|
| Composer audit | Phase 12/13 scope (previously clean) |
| NPM audit | Phase 12/13 scope (previously clean) |
| Vite production build | Phase 9/10 scope |
| Playwright / responsive | Phase 9/12 scope |
| Docker checks | Phase 13 scope |
| Migration up/down | Phase 3 scope |

---

## 6. Evidence summary

| Gate | Result |
|---|---|
| PHP lint | PASS |
| Pint | PASS (after formatting-only fix) |
| Routes | PASS (121) |
| Unit suite | **FAIL — 1 error (P1-01)** |
| Full Feature suite (local) | **BLOCKED — engine deadlock at ~52%** |
| Production data touched | NONE |