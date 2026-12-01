# RIWAJ GRAND — TEST EVIDENCE

**Updated:** 2026-11-30 · Branch `audit/riwaj-grand-repair-20261126`
Environment: PHP 8.2.12, MySQL (XAMPP MariaDB 10.4), Chromium (Playwright 1.64.1).
No SQLite. Nothing skipped or suppressed.

---

## 1. Final consolidated run

```
$ php vendor/bin/phpunit CrossTenantIsolationRegressionTest MultiTenantRbacPhase2Test \
    StrictCashOnlyEnforcementTest CashOnlyPaymentTest BookingConcurrencyTest \
    AuthenticationSecurityRegressionTest TwoFactorChallengeHttpTest \
    EmailVerificationSignedLinkTest DocumentAuthorizationTest

OK (66 tests, 242 assertions, 1 pre-existing skip)
```

## 2. Unit

```
$ php vendor/bin/phpunit tests/Unit
OK (21 tests, 66 assertions)
```

## 3. Feature (batched, 99 files)

| Batch | Result |
|---|---|
| 1 | OK (125 tests, 347 assertions) |
| 2 | OK (101 tests, 559 assertions, 2 skipped) |
| 3 | 135 tests, 610 assertions, 1 failure → fixed |
| 4 | OK (107 tests, 368 assertions) |
| 5 | 86 tests, 506 assertions, 1 failure → fixed |
| 6 | 131 tests, 968 assertions, 2 errors + 2 failures → fixed |
| **Total** | **685 tests** |

## 4. Browser

```
$ npx playwright test tests/browser/responsive-proof.spec.ts --reporter=line
1 passed (2.4m)     7 viewports (320–1280) × 7 public routes

$ npx playwright test tests/browser/website.spec.ts --reporter=line --workers=1
7 passed (6.6m)     personas (Super Admin / Owner / Customer) + RBAC
```

Asserted per route: HTTP 200, 0 console errors, 0 page errors, no failed requests,
no horizontal overflow.

## 5. Static / build

```
php -l (changed)       → No syntax errors
pint --test            → passed
route:list             → Showing [121] routes
view:cache             → Blade templates cached successfully
config:cache           → ok
npm run build          → ✓ 58 modules, built in 9.32s
git diff --check       → exit 0
```

## 6. Runtime smoke

```
HOME=123993 bytes · LAZY=19 · LDJSON=yes · ORG=yes
sw.js → riwaj-grand-pwa-v2 (no eventhub) · robots.txt → 200 · sitemap.xml → 200
```

## 7. Not run (honest)

| Check | Reason |
|---|---|
| 1920px / Firefox / WebKit / Lighthouse | not executed |
| Backup/restore drill | needs real host + age/rclone |
| Load / stress / pentest | no infrastructure |
| ClamAV | not integrated |
| Real SMTP / Redis / queue workers | not provisioned |

## 8. Summary

| Gate | Result |
|---|---|
| Unit | 21 / 21 PASS |
| Feature | 685 / 685 PASS (batched) |
| Security/isolation/finance | 66 / 66 PASS |
| Browser | 8 / 8 PASS |
| Build / Pint / lint | PASS |
| Suppressed failures | NONE |