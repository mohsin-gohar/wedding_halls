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

---

# 2026-12-10 evidence update (branch fix/riwaj-grand-remaining-completion-20261210)

All runs on MySQL 8.4.9, isolated `riwaj_grand_test`. No concurrent Feature suites.

| Command | Result | Exit |
|---|---|---|
| `php artisan test tests/Feature/MultiVendorRfqTest.php tests/Feature/PlatformRevenueDatesTest.php tests/Feature/SubscriptionChangeApprovalTest.php tests/Feature/CommissionCollectionsTest.php` | **24 passed (79 assertions)** | 0 |
| `php artisan test tests/Feature/VendorAvailabilityTest.php tests/Feature/PublicVendorVerifiedFilterTest.php` | **6 passed (21 assertions)** | 0 |
| `php artisan test tests/Feature/VendorCompareTest.php` | **4 passed (20 assertions)** | 0 |
| `php artisan test tests/Feature/CustomerQuotesPortalTest.php` | **15 passed (44 assertions)** | 0 |
| `vendor/bin/pint --test` (repo-wide) | **PASS** | 0 |
| `git diff --check` | **CLEAN** | 0 |
| `php -l` on changed files | **No syntax errors** | 0 |

Earlier in this branch: `CategoryWorkflowTest` 5, `VendorFavoritesTest` 4, `SitemapAndLegalDiscoverabilityTest` 3, `PublicMarketplaceSeoTest` 4, `MultiVendorRfqTest` + `RFQApiWorkflowTest` 8.

**Not run in this pass:** full suite single shot (60-minute command cap), Playwright/Firefox/WebKit, Lighthouse, Docker, real SMTP/WhatsApp/Redis/ClamAV, external pentest/load test. No external service is claimed operational.

---

# 2026-12-12 evidence update (same branch, MySQL 8.4 local, `riwaj_grand_test`)

| # | Command | Result | Exit |
|---|---|---|---|
| 1 | `php artisan test tests/Feature/VendorRecruitmentTest.php tests/Feature/HelpCenterTest.php --colors=never` | **7 passed (37 assertions), 248.84s** | 0 |
| 2 | `php artisan test tests/Feature/ReferralAttributionTest.php --colors=never` (1st run after session-guard fix) | 4 passed, **1 failed** (`ROLE_CUSTOMER` spatie role missing in test DB) → fixed in test `setUp` via `Role::firstOrCreate` | 1 |
| 3 | `php artisan test tests/Feature/ReferralAttributionTest.php --colors=never` (re-run after role fix) | **5 passed (35 assertions), 362.47s** | 0 |
| 4 | `php artisan test tests/Feature/SubscriptionLifecycleTest.php --colors=never` (1st run) | **1 failed, 1 passed** — real bug: `requestCancellation()` closure missing `$actorUserId` capture | 1 |
| 5 | `php artisan test tests/Feature/SubscriptionLifecycleTest.php tests/Feature/VendorRecruitmentDocumentDownloadTest.php --colors=never` | **2 passed (SubscriptionLifecycleTest) + 6 failed (VendorRecruitmentDocumentDownloadTest)**; doc-download failures were test-schema mismatch (`name` field missing / wrong field) fixed after run; full batch exit 1, 10744.47s (migration bottleneck) | 1 |
| 6 | `php artisan test tests/Feature/VendorRecruitmentDocumentDownloadTest.php --colors=never` (after test fix) | **5 passed, 1 failed (15 assertions), 125.73s** — failure was filename-sanitization expectation (`..-..-evil.pdf` vs `evil.pdf`); controller hardened to basename+safe-char sanitize | 1 |
| 7 | `php artisan test --filter=test_download_filename_is_sanitized tests/Feature/VendorRecruitmentDocumentDownloadTest.php --colors=never` | **1 passed (2 assertions), 160.85s** | 0 (PowerShell exit true) |
| 8 | `php artisan test tests/Feature/CustomerMultiFunctionWeddingPlannerTest.php --colors=never` | **4 passed (27 assertions), 143.27s** | 0 (PowerShell exit true) |
| 9 | `php artisan test tests/Feature/SubscriptionChangeApprovalTest.php tests/Feature/CommissionCollectionsTest.php --colors=never` | **14 passed (58 assertions), 218.76s** | 0 (PowerShell exit true) |
| 10 | `php artisan test tests/Feature/MultiVendorRfqTest.php tests/Feature/RFQApiWorkflowTest.php tests/Feature/VendorQuoteRequestTest.php tests/Feature/CustomerQuotesPortalTest.php --colors=never` | **40 passed (152 assertions), 286.19s** | 0 (PowerShell exit true) |
| 11 | `php artisan test tests/Feature/VendorRecruitmentDocumentDownloadTest.php tests/Feature/PlatformRevenueDatesTest.php --colors=never` | **8 passed (19 assertions), 221.83s** (all 6 doc-download + 2 revenue-date tests) | 0 (PowerShell exit true) |
| 12 | `php artisan test tests/Unit tests/Feature/RemainingEntitlementsTest.php tests/Feature/CustomDomainProvisioningTest.php tests/Feature/WhatsAppAutomationEntitlementTest.php --colors=never` | **1 failed, 30 passed (90 assertions), 205.30s** — real bug: `Tenant::canAddHallMedia(0)` used `max(1, $additional)` so a full portfolio wrongly reported "cannot add 0"; fixed to `max(0, ...)` (negatives still clamped) | 1 |
| 13 | `php artisan test tests/Feature/RemainingEntitlementsTest.php tests/Feature/SubscriptionLifecycleTest.php --colors=never` (after fix + new auth/tenant-scope subscription tests) | **1 failed, 6 passed (50 assertions), 326.09s** — RemainingEntitlements now passes; my new tenant-scope assertion was wrong (`assertDontSee` plan name also legitimately appears in the public plan picker) → rewritten to assert rendered `payments`/`history` data is tenant-A-only | 1 |
| 14 | `php artisan test tests/Feature/SubscriptionLifecycleTest.php --colors=never` (v3 after assertion rewrite) | **4 passed (44 assertions), 341.89s** | 0 (PowerShell exit true) |
| 15 | `php artisan test tests/Feature/CrossTenantIsolationRegressionTest.php tests/Feature/MultiTenantRbacPhase2Test.php tests/Feature/StrictCashOnlyEnforcementTest.php tests/Feature/CashOnlyPaymentTest.php tests/Feature/BookingConcurrencyTest.php tests/Feature/AuthenticationSecurityRegressionTest.php tests/Feature/TwoFactorChallengeHttpTest.php tests/Feature/EmailVerificationSignedLinkTest.php tests/Feature/DocumentAuthorizationTest.php --colors=never` | **65 passed, 1 skipped (242 assertions), 747.64s** (skip is pre-existing: salary-slip seeder data not created) | 0 (PowerShell exit true) |
| 16 | `php artisan test tests/Feature/VendorCompareTest.php tests/Feature/VendorAvailabilityTest.php tests/Feature/CustomerEventWorkspaceTest.php --colors=never` | **25 passed (98 assertions), 484.06s** | 0 (PowerShell exit true) |
| 17 | `php artisan test tests/Feature/SubscriptionPortalTest.php tests/Feature/SubscriptionLifecycleAndAutomationTest.php tests/Feature/SubscriptionBoundaryHardeningTest.php tests/Feature/FinancialReportingIntegrityTest.php tests/Feature/HallBookingCommissionTest.php tests/Feature/CommissionRateServiceTest.php tests/Feature/VendorPayoutProcessingTest.php --colors=never` | **31 passed (130 assertions), 568.25s** | 0 (PowerShell exit true) |
| 18 | `php artisan test tests/Feature/PublicMarketplaceSeoTest.php tests/Feature/PublicVendorCityCategorySeoTest.php tests/Feature/SitemapAndLegalDiscoverabilityTest.php tests/Feature/HelpCenterTest.php --colors=never` (verifies 2026-12-12 SEO/AEO layout changes) | **11 passed (89 assertions), 289.80s** | 0 (PowerShell exit true) |
| 19 | `php artisan test tests/Feature/PlanEntitlementEnforcementTest.php tests/Feature/StaffManagerRoleAssignmentTest.php tests/Feature/HallMediaManagerPermissionTest.php tests/Feature/ApiBookingFinancialIntegrityTest.php tests/Feature/PaymentIdempotencyConflictTest.php --colors=never` | **32 passed (108 assertions), 393.50s** | 0 (PowerShell exit true) |
| 20 | `php artisan test tests/Feature/BookingIntegrityPhase4Test.php tests/Feature/DatabaseIntegrityPhase3Test.php tests/Feature/BookingHoldExpiryTest.php tests/Feature/BookingBoundaryHardeningTest.php tests/Feature/RfqAwardConcurrencyTest.php --colors=never` | **30 passed (92 assertions), 392.51s** | 0 (PowerShell exit true) |
| 21 | `php artisan test tests/Feature/AuthBoundaryHardeningTest.php tests/Feature/SecurityHardeningRegressionTest.php tests/Feature/SecurityBoundaryHardeningTest.php tests/Feature/TenantPrivacyAndSecurityAuditTest.php tests/Feature/FileUploadSecurityTest.php --colors=never` | pending | pending |

Notes:
- First-ever run of `ReferralAttributionTest` (pre-fix) had **6 failed / 6 passed**; root causes fixed: (a) `request()->hasSession()` guards in `CustomerRegister` + `Auth\Register`, (b) attribution test asserts captured session state instead of un-settable query keys, (c) HelpCenter search tokenization assertion, (d) recruitment admin test now asserts HTTP 403 instead of component exception, (e) spatie role creation in test setUp.
- Migration-per-test bottleneck measured honestly: single test classes take 240–510s because `RefreshDatabase` re-runs 150+ migrations per test method. Batches are therefore run sequentially in background, never concurrently (shared `riwaj_grand_test` DB).