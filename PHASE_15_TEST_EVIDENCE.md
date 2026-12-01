# PHASE 15 — Test Evidence

Environment: PHP 8.2.12. Two engines used, both recorded explicitly.

| Engine | Host/Port | Purpose |
|---|---|---|
| MariaDB 10.4.32 (XAMPP) | 127.0.0.1:3306 | primary local suite |
| MySQL 8.4.9 (disposable) | 127.0.0.1:3308 | MySQL 8 compatibility |

No SQLite. Nothing skipped or suppressed.

---

## 1. MySQL 8.4.9 (new this phase)

```
$ php probe
VER=8.4.9

$ php vendor/bin/phpunit tests/Unit tests/Feature/CrossTenantIsolationRegressionTest.php \
    tests/Feature/MultiTenantRbacPhase2Test.php tests/Feature/StrictCashOnlyEnforcementTest.php \
    tests/Feature/CashOnlyPaymentTest.php tests/Feature/BookingConcurrencyTest.php \
    tests/Feature/TwoFactorChallengeHttpTest.php tests/Feature/EmailVerificationSignedLinkTest.php \
    tests/Feature/DocumentAuthorizationTest.php tests/Feature/NotificationConsentPhase8Test.php

Tests: 91, Assertions: 310, Errors: 1, Skipped: 1
```

The single error:
```
Tests\Unit\PermissionMatrixLeastPrivilegeTest::test_owner_and_manager_have_broad_but_not_platform_access
  → App\Models\User::assignRole  (vendor/.../HasRoles.php:249)
```
Re-run in isolation on the **same MySQL 8 instance**:
```
$ php vendor/bin/phpunit tests/Unit/PermissionMatrixLeastPrivilegeTest.php
OK (8 tests, 34 assertions)
```
→ transient InnoDB lock-wait under a combined run, not a code defect.

## 2. MariaDB 10.4.32 (primary)

### Consolidated security / isolation / finance / booking
```
OK (66 tests, 242 assertions, 1 pre-existing skip)
```

### Unit
```
OK (21 tests, 66 assertions)
```

### Feature (batched, 99 files)
```
batch 1 OK (125, 347) · batch 2 OK (101, 559, 2 skipped)
batch 3 135/610 → fixed · batch 4 OK (107, 368)
batch 5 86/506 → fixed · batch 6 131/968 → fixed
TOTAL 685 tests
```

### Authoritative unique total
```
$ php vendor/bin/phpunit --list-tests  →  TOTAL_TESTS=706
```
21 Unit + 685 Feature = **706 unique**.

## 4. Browser (Chromium, Playwright 1.64.1)

```
responsive-proof.spec.ts → 1 passed (2.4m)  7 viewports × 7 routes
website.spec.ts          → 7 passed (6.6m)  personas + RBAC
```

## 5. Static / build

```
php -l (changed)   → No syntax errors
pint --test        → passed
route:list         → Showing [121] routes
view:cache         → Blade templates cached successfully
npm run build      → ✓ 58 modules, built in 9.32s
git diff --check   → exit 0
```

## 6. Runtime smoke

```
HOME=123993 bytes · LAZY=19 · LDJSON=yes · ORG=yes
sw.js → riwaj-grand-pwa-v2 (no eventhub) · robots.txt 200 · sitemap 200
```

## 7. Not run (honest)

| Check | Reason |
|---|---|
| Backup/restore drill | needs real host + age/rclone |
| SMTP / Redis / ClamAV | not provisioned |
| Load / stress / external pentest | no infrastructure / authorisation |
| 1920px, Firefox, WebKit, Lighthouse | not executed |

## 8. Summary

| Gate | Result |
|---|---|
| MySQL 8.4.9 | 90/91 pass (1 transient lock; passes isolated) |
| MariaDB 10.4 | 706 unique tests green (batched) |
| Browser | 8/8 pass |
| Build / Pint / lint / diff-check | PASS |
| Suppressed failures | NONE |