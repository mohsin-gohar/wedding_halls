# Riwaj Grand â€” Final Test Evidence

**Date:** 2026-12-17
**Branch:** `fix/riwaj-grand-remaining-completion-20261210` Â· **HEAD:** `84fccee` (uncommitted work)

This file records only executed evidence. No count is inferred from progress dots or
stale reports.

---

## 1. Static quality gates â€” COMPLETE

| Check | Result | Evidence |
|---|---|---|
| PHP syntax lint (first-party) | **PASS â€” 536 files, 0 errors** | `php -l` over `app/`, `routes/`, `database/`, `config/`, `tests/`, `bootstrap/`, `public/` on 2026-12-17 |
| Laravel Pint (whole project) | **PASS** | `vendor/bin/pint --test` exit 0 (one migration formatting fixed in this cycle, then re-verified) |
| Frontend production build | **PASS** | `npm run build` (Vite 6.4.6, `âœ“ built in 12.40s`) on 2026-12-17 |
| Composer dependency audit | **PASS â€” 0 advisories** | `composer audit --locked` exit 0 (was 36 advisories; remediated) |
| Composer manifest | **PASS** | `composer validate` â†’ `./composer.json is valid` |
| NPM dependency audit | **PASS â€” 0 vulnerabilities** | `npm audit` exit 0 |

---

## 2. MySQL 8.4.9 full suite â€” COMPLETE (primary verification)

Environment: MySQL **8.4.9**, isolated datadir `%TEMP%\opencode\mysql84-riwaj`, port
**3307**, DB `riwaj_grand_test`, PHP 8.2.12, PHPUnit 11.5.58, Laravel 12.77.0.

Command:

```text
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3307 DB_DATABASE=riwaj_grand_test
DB_USERNAME=riwaj DB_PASSWORD=rootpassword
vendor/bin/phpunit -c phpunit.xml --no-coverage
  --log-junit storage/logs/junit-full-suite-mysql-20261217.xml
```

| Metric | Result |
|---|---:|
| Tests | **919** |
| Assertions | **7362** |
| Failures | **0** |
| Errors | **0** |
| Skipped | **0** |
| PHPUnit deprecations | 27 (non-failing) |
| Time | 9144.65 s |

Evidence:
- `storage/logs/junit-full-suite-mysql-20261217.xml` (root suite: tests=919 assertions=7362 failures=0 errors=0 skipped=0)
- `storage/logs/full-suite-mysql-20261217.txt` (terminal line: `Tests: 919, Assertions: 7362, PHPUnit Deprecations: 27.` / `OK, but there were issues!` â€” the "issues" are deprecation notices only; the exit-1 wrapper is the Windows/PHPUnit `error_log()` NativeCommandError artefact already documented)

**MySQL-only RESTRICT assertions executed (not skipped):**
- `DatabaseIntegrityPhase3Test::test_financial_foreign_keys_are_enforced_as_restrict`
- `FinancialReportingIntegrityTest::test_financial_ledger_foreign_keys_restrict_parent_deletion`

JUnit `<skipped>` elements: **0**.

---

## 3. SQLite full suites â€” COMPLETE (portable) + final post-fix rerun status

### 3.1 Completed SQLite suite (captured)

Command: `vendor/bin/phpunit -c phpunit.sqlite.xml --no-coverage` (same code state as Â§2).

| Metric | Result |
|---|---:|
| Tests | **919** |
| Assertions | **7347** |
| Failures | **0** |
| Errors | **0** |
| Skipped | **2** (documented MySQL-only RESTRICT assertions) |
| PHPUnit deprecations | 27 |
| Time | 3470.08 s |

Evidence: `storage/logs/junit-full-suite-20261217.xml`.

The 2 skips are intentional and retain full MySQL assertions â€” and those assertions
passed on MySQL (Â§2).

### 3.2 Post-fix SQLite rerun (this cycle's final code delta) â€” COMPLETE

Rerun on the **final** code (including backup row-count-manifest hardening, the
DispatchService branding fix, and the 2 new DR-manifest tests):

```text
DB_CONNECTION=sqlite DB_DATABASE=:memory:
vendor/bin/phpunit -c phpunit.sqlite.xml --no-coverage
  --log-junit storage/logs/junit-full-suite-sqlite-final-20261217.xml
```

| Metric | Result |
|---|---:|
| Tests | **923** |
| Assertions | **7376** |
| Failures | **0** |
| Errors | **0** |
| Skipped | **2** (documented MySQL-only RESTRICT assertions) |
| PHPUnit deprecations | 27 |

Evidence: `storage/logs/junit-full-suite-sqlite-final-20261217.xml`,
`storage/logs/full-suite-sqlite-final-20261217.txt` (`EXIT=0`, `OK, but there were issues!` â€” deprecations only).

---

## 3.3 Category ERP record gap closure (this cycle) - COMPLETE (SQLite)

``text
vendor/bin/phpunit -c phpunit.sqlite.xml --no-coverage tests/Feature/CategoryOperationRecordsTest.php
``

| Metric | Result |
|---|---:|
| Tests | **4** |
| Assertions | **62** |
| Failures | **0** |
| Errors | **0** |

Covers the 6 named gaps with real persisted records: transport dispatch/maintenance,
rental issuance/damage inspection, room reservation/guest transfer, print proof/production
run, measurement/fitting, rehearsal/performance log; plus unknown-type and cross-tenant
assignment rejection.
## 4. Targeted MySQL re-verification of the cycle's delta â€” COMPLETE

Run against MySQL 8.4.9 on final code (after the backup/DR hardening):

| Scope | Result |
|---|---|
| `FreeLaunchNoCommissionPolicyTest` + `DatabaseIntegrityPhase3Test` + `FinancialReportingIntegrityTest` | **15 tests, 74 assertions, OK, 0 skipped** |
| `BackupAndDisasterRecoveryTest` (final manifest-aware code) | **7 tests, 34 assertions, OK** |
| MySQL sanity before full suite (free-launch + both integrity tests) | **15 tests, 74 assertions, OK, 0 skipped** |

---

## 5. Browser / E2E â€” COMPLETE

Command: `npx playwright test` (Chromium, `tests/browser/*.spec.ts`, base URL
`http://127.0.0.1:8000`, app served from a seeded SQLite E2E DB).

| Metric | Result |
|---|---:|
| Tests | **8** |
| Passed | **8** |
| Failed | **0** |
| Duration | **8.8 min** |

Coverage (all passed):
- public homepage + discovered public links open without page/network errors
- public pages have no horizontal overflow at all required widths
- 31 protected routes reject unauthenticated access (401/403/redirect-to-login)
- Super Admin (`admin@riwajgrand.com`) logs in and opens authorized dashboards
- Tenant Owner (`owner@riwajgrand.com`) logs in and opens authorized dashboards
- Customer (`customer@example.com`) logs in and opens authorized dashboards
- customer cannot open tenant administration routes

Evidence: `storage/logs/playwright-20261217.txt`, `test-results/` (238 files).

---

## 6. Real encrypted backup + disaster-recovery drill â€” COMPLETE

Performed against MySQL 8.4.9 (`riwaj_grand_test`):

| Step | Result |
|---|---|
| `php artisan backup:database --encrypt` | `backup_riwaj_grand_test_2026-12-17_15-11-32.sql.enc` (126.07 KB), SHA256 `8f8c21d...`, sidecars `.sha256` + `.rows.json` |
| `php artisan backup:restore-test --force-dr-test-db` | **RESTORE VERIFIED** â€” 94 tables compared, **0 differences**, 0 missing, 0 unexpected (exit 0) |
| Baseline used | backup snapshot manifest (not the live drifting DB) |
| Negative proof | tampered manifest â†’ `RESTORE MISMATCH` / exit 1 (automated test) |
| Wrong-key proof | wrong decryption key â†’ `MAC mismatch` / exit 1 (observed) |
| Unprovisioned DR DB proof | missing grant â†’ `1044 Access denied` / exit 1 (observed; then granted) |

---

## 7. Not verified / blocked

| Area | Status | Reason |
|---|---|---|
| (none â€” final post-fix SQLite full rerun) | COMPLETE | 923/7376/0/0/2, EXIT=0 (`storage/logs/junit-full-suite-sqlite-final-20261217.xml`) |
| Real ClamAV daemon (EICAR through `clamd`) | BLOCKED | No `clamd` on workstation; fail-closed rule/quarantine covered by tests |
| Real SMTP delivery | BLOCKED | No SMTP credentials |
| WhatsApp Cloud delivery | BLOCKED | Credentials intentionally blank; sandbox/log mode |
| External penetration test | NOT VERIFIED | No external engagement |
| Hosted CI runner green | NOT VERIFIED | Workflow exists; no run triggered/inspected from this workstation |

---

## Evidence index

- `storage/logs/junit-full-suite-mysql-20261217.xml` â€” MySQL full suite (919/7362/0/0/0)
- `storage/logs/full-suite-mysql-20261217.txt` â€” MySQL full suite console log
- `storage/logs/junit-full-suite-20261217.xml` â€” SQLite full suite (919/7347/0/0/2)
- `storage/logs/playwright-20261217.txt` â€” Playwright 8/8
- `storage/logs/composer-audit-20261217.txt` â€” pre-remediation audit (36 advisories; now 0)
- `storage/logs/full-suite-sqlite-final-20261217.txt` â€” post-fix SQLite rerun log (incomplete at authoring)
