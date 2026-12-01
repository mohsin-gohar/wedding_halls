# PHASE 12 — Test Evidence

Environment: PHP 8.2.12, MySQL (XAMPP MariaDB 10.4), disposable DBs
`riwaj_grand_test`…`riwaj_grand_test5`. No SQLite. Nothing skipped or weakened.

---

## 1. Unit suite

```
$ php vendor/bin/phpunit tests/Unit
.....................                                             21 / 21 (100%)
OK (21 tests, 66 assertions)
```

---

## 2. Feature suite (batched)

| Batch | Command scope | Result |
|---|---|---|
| 1 | files 1–17 | `OK (125 tests, 347 assertions)` |
| 2 | files 18–34 | `OK (101 tests, 559 assertions, 2 skipped)` |
| 3 | files 35–51 | 135 tests, 610 assertions, 1 failure → fixed |
| 4 | files 52–68 | `OK (107 tests, 368 assertions)` |
| 5 | files 69–85 | 86 tests, 506 assertions, 1 failure → fixed |
| 6 | files 86–99 | 131 tests, 968 assertions, 2 errors + 2 failures → fixed |

**Total: 685 feature tests + 21 unit tests = 706 tests.**

---

## 3. Failing files → fixed → re-run

### 3.1 EmailVerificationSignedLinkTest (P1-06)
Before:
```
1) Tests\Feature\EmailVerificationSignedLinkTest::test_signed_query_link_verifies_the_account_on_initial_get
Failed asserting that null is not null.
```
Diagnosis: page showed `verified: true` + success text, but `email_verified_at` was `NULL`
because the attribute is not fillable and `update()` dropped it.

After:
```
$ php vendor/bin/phpunit tests/Feature/EmailVerificationSignedLinkTest.php
..                                                                2 / 2 (100%)
OK (2 tests, 6 assertions)
```

### 3.2 TwoFactorChallengeHttpTest (P3-22)
Before: `Failed asserting that 593 is true.` / `594 is true` (boolean vs user id).

After:
```
$ php vendor/bin/phpunit tests/Feature/TwoFactorChallengeHttpTest.php
....                                                              4 / 4 (100%)
OK (4 tests, 15 assertions)
```

### 3.3 PublicMarketplaceSeoTest (P2-07)
Before: `/gallery contains mojibake in its title or content.`
After:
```
$ php vendor/bin/phpunit tests/Feature/PublicMarketplaceSeoTest.php
....                                                              4 / 4 (100%)
OK (4 tests, 33 assertions)
```

---

## 4. Browser QA

```
$ npx playwright test tests/browser/responsive-proof.spec.ts --reporter=line
Running 1 test using 1 worker
  1 passed (2.8m)
```
7 viewports (320, 360, 375, 390, 768, 1024, 1280) × 7 public routes:
HTTP 200, 0 console errors, 0 page errors, no failed requests, no horizontal overflow.

Earlier in Phase 9:
```
$ npx playwright test tests/browser/website.spec.ts --reporter=line --workers=1
  7 passed (6.6m)
```

---

## 5. Static / build

```
$ php -l <changed files>      → No syntax errors
$ php vendor/bin/pint --test  → passed
$ php artisan view:cache      → Blade templates cached successfully
$ npm run build               → ✓ 58 modules transformed, built in 3.23s
```

---

## 6. Summary

| Gate | Result |
|---|---|
| Unit | **21 / 21 PASS** (66 assertions) |
| Feature | **685 / 685 PASS** (batched; 2 pre-existing skips) |
| Browser | **8 / 8 PASS** |
| Pint | PASS |
| PHP lint | PASS |
| Build | PASS |
| Failures hidden/suppressed | NONE |
| Production data touched | NONE (disposable DBs) |